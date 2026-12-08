<?php

/*
 * Page linking — permission run through the real application (not the unit runner).
 *
 * Usage, inside the app container:  php link_permission.php <app root> <plugin source root> <linked template>
 * (the test page `builder-link-b` must hold the code of <linked template>).
 *
 * - Every `Plugins\G7\Builder\` class is loaded from <plugin source root>/src (checked), and the plugin's API routes
 *   file from the same tree is registered again under `api/g7bft/` with the app's `api` middleware group, so the
 *   route middleware, the controllers, PageLinks and CorePageGateway under test are the ones in that tree.
 * - Users are unsaved core User objects whose role grants are given (the core permission and scope checks run as
 *   they are). Four users: builder permission yes/no x page update permission yes/no.
 * - Page bodies are never saved: the page gateway is the real CorePageGateway (module check, page reads, edit right)
 *   with saveContent recorded instead. Everything runs in one database transaction that is rolled back, with the
 *   cache and log default stores switched to in-memory / null; database writes are counted and reported.
 * - Prints only counts and case names (no response bodies). Exit 0 when every check passed.
 */

use App\Models\User;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\Sirsoft\Page\Models\Page;
use Plugins\G7\Builder\Store\BundleStore;
use Plugins\G7\Builder\Support\CorePageGateway;
use Plugins\G7\Builder\Support\PageGateway;

// <linked template>: an existing `embed-` template linked to the test page (it is deleted and rolled back)
[$appRoot, $srcRoot, $linked] = [rtrim((string) ($argv[1] ?? ''), '/'), rtrim((string) ($argv[2] ?? ''), '/'), (string) ($argv[3] ?? '')];
if (! is_file($appRoot.'/vendor/autoload.php') || ! is_dir($srcRoot.'/src') || preg_match('/^embed-[a-z0-9-]{1,32}$/', $linked) !== 1) {
    fwrite(STDERR, "usage: link_permission.php <app root> <plugin source root> <linked template>\n");
    exit(2);
}

require $appRoot.'/vendor/autoload.php';

// the source tree under test wins over the installed plugin (registered first, prepended)
spl_autoload_register(static function (string $class) use ($srcRoot): void {
    $prefix = 'Plugins\\G7\\Builder\\';
    if (str_starts_with($class, $prefix)) {
        $file = $srcRoot.'/src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
        if (is_file($file)) {
            require $file;
        }
    }
}, true, true);

$app = require $appRoot.'/bootstrap/app.php';
$kernel = $app->make(HttpKernel::class);
// some providers read the current request while booting (a web request always has one)
$app->instance('request', Request::create('/api/g7bft/', 'GET'));
$kernel->bootstrap();

$pass = 0;
$fail = [];
$check = static function (bool $ok, string $name) use (&$pass, &$fail): void {
    if ($ok) {
        $pass++;
    } else {
        // the last status code helps tell a refusal from a routing or boot problem (codes only, no bodies)
        $fail[] = $name.' [last status '.($GLOBALS['g7bft_status'] ?? '-').']';
    }
};

config(['logging.channels.g7bft' => ['driver' => 'monolog', 'handler' => Monolog\Handler\NullHandler::class]]);
app('log')->setDefaultDriver('g7bft');
app('cache')->setDefaultDriver('array');

$writes = 0;
DB::listen(static function ($q) use (&$writes): void {
    if (preg_match('/^\s*(insert|update|delete|replace|create|alter|drop|truncate)\b/i', $q->sql) === 1) {
        $writes++;
    }
});

final class G7bFtGateway implements PageGateway
{
    /** @var list<string> */
    public array $log = [];

    public function __construct(private readonly CorePageGateway $core, private readonly string $linked) {}

    public function available(): bool
    {
        return $this->core->available();
    }

    public function pages(int $limit, int $afterId = 0): array
    {
        return $this->core->pages($limit, $afterId);
    }

    public function find(int $id): ?array
    {
        return $this->core->find($id);
    }

    public function versions(int $id, int $limit, int $offset = 0): array
    {
        return $this->core->versions($id, $limit, $offset);
    }

    public function saveContent(int $id, array|string $content): int
    {
        // recorded only — with whether the template under delete still existed at that moment
        $this->log[] = 'save:'.$id.':'.(app(BundleStore::class)->exists($this->linked) ? 'bundle-present' : 'bundle-gone');

        return 0;
    }
}

final class G7bFtUser extends User
{
    /** @var array<string, array<int, array{type: string|null, scope_type: string|null}>> */
    public array $grants = [];

    protected function permissionGrants(): array
    {
        return $this->grants;
    }
}

$gateway = new G7bFtGateway(new CorePageGateway, $linked);
$app->instance(PageGateway::class, $gateway);

Route::prefix('api/g7bft')->name('g7bft.')->middleware('api')->group($srcRoot.'/src/routes/api.php');
app('router')->getRoutes()->refreshNameLookups();
app('router')->getRoutes()->refreshActionLookups();

foreach ([
    Plugins\G7\Builder\Support\PageLinks::class,
    Plugins\G7\Builder\Support\CorePageGateway::class,
    Plugins\G7\Builder\Http\Controllers\Admin\LinkAdminController::class,
    Plugins\G7\Builder\Http\Controllers\Admin\BundleAdminController::class,
] as $class) {
    $check(str_starts_with((string) (new ReflectionClass($class))->getFileName(), $srcRoot.'/src/'), 'loaded from the tree under test: '.$class);
}

$pageB = (int) Page::query()->where('slug', 'builder-link-b')->value('id');
$check($pageB > 0, 'test page builder-link-b exists');

$user = static function (bool $builder, bool $page): G7bFtUser {
    $u = new G7bFtUser;
    $u->forceFill(['id' => 900000001, 'name' => 'g7bft', 'email' => 'g7bft@invalid.test', 'language' => 'ko', 'status' => App\Enums\UserStatus::Active->value]);
    $u->exists = false;
    $admin = [['type' => 'admin', 'scope_type' => null]];
    $u->grants = ($builder ? ['g7-builder.pages.manage' => $admin] : []) + ($page ? ['sirsoft-page.pages.update' => $admin] : []);

    return $u;
};

$call = static function (G7bFtUser $u, string $method, string $uri, ?array $body = null) use ($app, $kernel): array {
    $app['auth']->forgetGuards();
    $app['auth']->guard('sanctum')->setUser($u);
    $server = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'];
    // the app's own address (trusted host check); never printed
    $request = Request::create(rtrim((string) config('app.url'), '/').'/api/g7bft/'.$uri, $method, [], [], [], $server, $body === null ? null : (string) json_encode($body));
    $response = $kernel->handle($request);
    $json = json_decode((string) $response->getContent(), true);
    $GLOBALS['g7bft_status'] = $response->getStatusCode().(is_array($json) && isset($json['message']) && is_string($json['message']) && preg_match('/^[a-z0-9_.]+$/', $json['message']) === 1 ? ' '.$json['message'] : '')
        .(is_array($json) ? ' keys='.implode(',', array_keys($json)).(is_array($json['data'] ?? null) ? ' data='.implode(',', array_keys($json['data'])) : '') : '');

    return [$response->getStatusCode(), is_array($json) ? $json : []];
};

DB::beginTransaction();
try {
    foreach ([[false, false], [false, true], [true, false], [true, true]] as [$b, $p]) {
        $name = 'builder '.($b ? 'yes' : 'no').' / page '.($p ? 'yes' : 'no');
        $u = $user($b, $p);
        $before = count($gateway->log);

        [$s, $j] = $call($u, 'GET', 'admin/links');
        $ids = array_column($j['data']['pages'] ?? [], 'id');
        if (! $b) {
            $check($s === 403, "$name: links list refused (403)");
        } else {
            $check($s === 200, "$name: links list 200");
            $check(in_array($pageB, $ids, true) === $p, "$name: test page ".($p ? 'listed' : 'not listed'));
            $check($p || $ids === [], "$name: no page titles handed out without edit right");
        }

        [$s] = $call($u, 'POST', 'admin/pages/embed-showcase/links', ['page_id' => $pageB, 'where' => 'end']);
        $check($s === ($b && $p ? 200 : 403), "$name: link ".($b && $p ? 'allowed' : 'refused (403)'));

        [$s] = $call($u, 'DELETE', 'admin/pages/'.$linked.'/links/'.$pageB);
        $check($s === ($b && $p ? 200 : 403), "$name: unlink ".($b && $p ? 'allowed' : 'refused (403)'));

        $check(count($gateway->log) - $before === ($b && $p ? 2 : 0), "$name: page saves ".($b && $p ? '2' : '0'));
    }

    // template delete with "remove the codes too": the template goes first, then the page codes
    $gateway->log = [];
    [$s, $j] = $call($user(true, true), 'DELETE', 'admin/bundles/'.$linked.'?codes=1');
    $check($s === 200, 'delete with codes: 200');
    $check($gateway->log !== [] && ! in_array('save:'.$pageB.':bundle-present', $gateway->log, true), 'delete with codes: every page save after the template was gone');
    $check(($j['data']['codes_module_missing'] ?? null) === false && ($j['data']['codes_truncated'] ?? null) === false, 'delete with codes: module and limit flags false');
} finally {
    DB::rollBack();
}

$check(app(BundleStore::class)->exists($linked), 'rolled back: the template is still there');

echo 'DB 쓰기 문(되돌림 안에서) '.$writes.PHP_EOL;
foreach ($fail as $name) {
    echo '실패: '.$name.PHP_EOL;
}
echo '통과 '.$pass.' / 실패 '.count($fail).PHP_EOL;
exit($fail === [] ? 0 : 1);
