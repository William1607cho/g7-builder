<?php

/*
 * Preset slots — run through the real application (not the unit runner), like link_permission.php.
 *
 * Usage, inside the app container:  php preset_slots.php <app root> <plugin source root>
 *
 * - Classes and the API routes file come from <plugin source root> (routes registered again under `api/g7bft/`).
 * - Users are unsaved core User objects with given role grants. Everything runs in one database transaction that is
 *   rolled back (cache: in-memory, log: null); slot rows written by the checks never stay.
 * - Checks: overwrite/reset need the builder permission; `?preset=N` gives the overwritten slot only to the builder
 *   permission and the bundled default (same body as its string id) to guests and other members; slot rows are not
 *   listed as templates and `embed-preset-N` is an empty template.
 * - Prints only counts and case names. Exit 0 when every check passed.
 */

use App\Models\User;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Plugins\G7\Builder\Presets\PresetSlots;

[$appRoot, $srcRoot] = [rtrim((string) ($argv[1] ?? ''), '/'), rtrim((string) ($argv[2] ?? ''), '/')];
if (! is_file($appRoot.'/vendor/autoload.php') || ! is_dir($srcRoot.'/src')) {
    fwrite(STDERR, "usage: preset_slots.php <app root> <plugin source root>\n");
    exit(2);
}

require $appRoot.'/vendor/autoload.php';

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
$app->instance('request', Request::create('/api/g7bft/', 'GET'));
$kernel->bootstrap();

$pass = 0;
$fail = [];
$check = static function (bool $ok, string $name) use (&$pass, &$fail): void {
    if ($ok) {
        $pass++;
    } else {
        $fail[] = $name.' [last status '.($GLOBALS['g7bft_status'] ?? '-').']';
    }
};

config(['logging.channels.g7bft' => ['driver' => 'monolog', 'handler' => Monolog\Handler\NullHandler::class]]);
app('log')->setDefaultDriver('g7bft');
app('cache')->setDefaultDriver('array');

final class G7bFtSlotUser extends User
{
    /** @var array<string, array<int, array{type: string|null, scope_type: string|null}>> */
    public array $grants = [];

    protected function permissionGrants(): array
    {
        return $this->grants;
    }
}

Route::prefix('api/g7bft')->name('g7bft.')->middleware('api')->group($srcRoot.'/src/routes/api.php');
app('router')->getRoutes()->refreshNameLookups();
app('router')->getRoutes()->refreshActionLookups();

$check(str_starts_with((string) (new ReflectionClass(PresetSlots::class))->getFileName(), $srcRoot.'/src/'), 'loaded from the tree under test');

$member = static function (bool $builder): G7bFtSlotUser {
    $u = new G7bFtSlotUser;
    $u->forceFill(['id' => 900000002, 'name' => 'g7bft', 'email' => 'g7bft@invalid.test', 'language' => 'ko', 'status' => App\Enums\UserStatus::Active->value]);
    $u->exists = false;
    $u->grants = $builder ? ['g7-builder.pages.manage' => [['type' => 'admin', 'scope_type' => null]]] : [];

    return $u;
};

$call = static function (?G7bFtSlotUser $u, string $method, string $uri, ?array $body = null) use ($app, $kernel): array {
    $app['auth']->forgetGuards();
    if ($u !== null) {
        $app['auth']->guard('sanctum')->setUser($u);
    }
    $server = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'];
    $request = Request::create(rtrim((string) config('app.url'), '/').'/api/g7bft/'.$uri, $method, [], [], [], $server, $body === null ? null : (string) json_encode($body));
    $response = $kernel->handle($request);
    $json = json_decode((string) $response->getContent(), true);
    $GLOBALS['g7bft_status'] = (string) $response->getStatusCode();

    return [$response->getStatusCode(), is_array($json) ? $json : []];
};

DB::beginTransaction();
try {
    $builder = $member(true);
    $other = $member(false);

    // overwrite / reset: builder permission only
    [$s] = $call($other, 'PUT', 'admin/presets/2', ['page' => 'home', 'mode' => 'direct']);
    $check($s === 403, 'overwrite without builder permission refused (403)');
    [$s] = $call($builder, 'PUT', 'admin/presets/5', ['page' => 'home', 'mode' => 'direct']);
    $check($s === 404, 'slot 5 has no route (404)');
    [$s] = $call($builder, 'PUT', 'admin/presets/2', ['page' => 'home', 'mode' => 'direct']);
    $check($s === 200, 'overwrite slot 2 with home (200)');
    [$s, $j] = $call($builder, 'GET', 'admin/presets');
    $cards = $j['data'] ?? [];
    $check($s === 200 && array_column($cards, 'slot') === [1, 2, 3, 4], 'four cards');
    $check(($cards[1]['modified'] ?? null) === true && ($cards[1]['from'] ?? null) === 'home', 'slot 2 overwritten from home');

    // public ?preset=2: overwritten only for the builder permission
    [, $g2] = $call(null, 'GET', 'pages/home?preset=2');
    [, $gm] = $call(null, 'GET', 'pages/home?preset=magazine');
    [, $o2] = $call($other, 'GET', 'pages/home?preset=2');
    [, $b2] = $call($builder, 'GET', 'pages/home?preset=2');
    $shown = static fn (array $j): string => json_encode([$j['data']['preset'] ?? null, $j['data']['is_preset'] ?? null, isset($j['data'])]);
    $check(($g2['data']['preset'] ?? null) === 'magazine' && ($g2['data'] ?? 1) === ($gm['data'] ?? 2), 'guest: slot 2 = magazine (same data as ?preset=magazine) '.$shown($g2).' '.$shown($gm));
    $check(($o2['data']['preset'] ?? null) === 'magazine', 'member without builder permission: default '.$shown($o2));
    $check(($b2['data']['preset'] ?? null) === '2' && ($b2['data']['is_preset'] ?? null) === true, 'builder permission: the overwritten slot');

    // not a template, not a page code target
    [, $list] = $call($builder, 'GET', 'admin/bundles');
    $keys = array_column($list['data'] ?? [], 'key');
    $check($keys !== [] && preg_grep('/^preset-/', $keys) === [], 'slot rows are not listed as templates');
    [$s, $e] = $call(null, 'GET', 'pages/embed-preset-2');
    $check($s === 200 && ($e['data']['has_sections'] ?? null) === false, 'embed-preset-2 is an empty template');

    // back to default
    [$s] = $call($other, 'DELETE', 'admin/presets/2');
    $check($s === 403, 'reset without builder permission refused (403)');
    [$s, $r] = $call($builder, 'DELETE', 'admin/presets/2');
    $check($s === 200 && ($r['data']['was_modified'] ?? null) === true, 'reset slot 2 (200)');
    [, $b2] = $call($builder, 'GET', 'pages/home?preset=2');
    $check(($b2['data']['preset'] ?? null) === 'magazine', 'after reset the builder sees the default too');
} finally {
    DB::rollBack();
}

$check(DB::table('builder_pages')->where('status', PresetSlots::STATUS)->count() === 0, 'rolled back: no slot rows');

foreach ($fail as $name) {
    echo '실패: '.$name.PHP_EOL;
}
echo '통과 '.$pass.' / 실패 '.count($fail).PHP_EOL;
exit($fail === [] ? 0 : 1);
