<?php

namespace Plugins\G7\Builder\Console\Commands;

use Illuminate\Console\Command;
use Plugins\G7\Builder\Schema\IconRef;
use Plugins\G7\Builder\Schema\ImageRef;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Schema\SanitizeResult;
use Plugins\G7\Builder\Store\BundleStore;
use Plugins\G7\Builder\Support\BundleLabel;
use Plugins\G7\Builder\Support\IconFiles;
use Plugins\G7\Builder\Support\ImageFiles;
use Plugins\G7\Builder\Support\PageEditor;
use Plugins\G7\Builder\Support\PageKeys;
use Plugins\G7\Builder\Support\PageWriter;
use Plugins\G7\Builder\Support\SafeLog;
use Throwable;

/**
 * Checks and cleans a layout JSON file and puts it into the draft; with `--publish` it is published too.
 *
 *   php artisan g7-builder:page-import <absolute path> --page=home [--publish]
 *   php artisan g7-builder:page-import <absolute path> --page=embed-<name> [--label=<display name>] [--publish]
 *
 * When the check fails nothing is written. The output has counts, warnings and errors, not the layout. A template that
 * does not exist is made in the same transaction once the file has passed (the admin screen's own checks and limit;
 * display name: `--label`, else the name). The name and display name of one that exists are not changed (the key comes
 * from `--page` only; a key or name inside the file is dropped).
 */
class PageImportCommand extends Command
{
    protected $signature = 'g7-builder:page-import
        {file : 구성 JSON 파일 절대경로}
        {--page=home : 페이지 키(home 또는 embed-<이름>)}
        {--label= : 빌더 템플릿을 새로 만들 때의 표시 이름(없으면 이름)}
        {--publish : 초안을 넣은 뒤 발행까지 한다}';

    protected $description = '빌더 구성 JSON 을 검증·정제해 초안으로 넣습니다(--publish 면 발행까지).';

    public function handle(PageSanitizer $sanitizer, PageWriter $writer, BundleStore $bundles, ?ImageFiles $images = null, ?IconFiles $icons = null): int
    {
        $page = (string) $this->option('page');
        $file = (string) $this->argument('file');

        if (! PageKeys::isValid($page)) {
            $this->error('허용되지 않은 페이지 키입니다: '.$page);

            return self::INVALID;
        }

        $label = null;

        if (PageKeys::isEmbed($page) && ! $bundles->exists($page)) {
            $label = BundleLabel::clean($this->option('label') ?? PageKeys::name($page));

            if ($label === null) {
                $this->error('표시 이름은 1~50자로 적어 주세요(줄바꿈·제어 문자 없이).');

                return self::INVALID;
            }
        } elseif ($this->option('label') !== null) {
            $this->line('경고: --label 은 새 빌더 템플릿을 만들 때만 씁니다(지금 표시 이름은 바꾸지 않음).');
        }

        $result = $this->readConfig($file, $sanitizer, $page);

        if (is_int($result)) {
            return $result;
        }

        try {
            $result = $this->dropMissing($result, $images, $icons);
        } catch (Throwable $e) {
            SafeLog::error('page import failed', $e);
            $this->error('올린 이미지·아이콘을 확인하지 못했습니다(예외 '.SafeLog::shortName($e).').');
            $this->line('결과: 쓰지 않음');

            return self::FAILURE;
        }

        return $this->write($bundles, $writer, $page, $label, $result);
    }

    /**
     * A file from another site may point at uploaded images and icons this site does not have: those references are
     * emptied (an image's address, if any, is used instead; an icon's item shows its name) and only their number is told.
     */
    private function dropMissing(SanitizeResult $result, ?ImageFiles $images, ?IconFiles $icons): SanitizeResult
    {
        $config = $result->config ?? [];

        if ($images !== null) {
            $kept = ImageRef::dropMissing($config, $images->exists(...));
            $this->tellDropped('올린 이미지', '장', count(ImageRef::collect($config)) - count(ImageRef::collect($kept)));
            $config = $kept;
        }
        if ($icons !== null) {
            $kept = IconRef::dropMissing($config, $icons->exists(...));
            $this->tellDropped('올린 아이콘', '개', count(IconRef::collect($config)) - count(IconRef::collect($kept)));
            $config = $kept;
        }

        return SanitizeResult::ok($config, $result->notes);
    }

    private function tellDropped(string $what, string $unit, int $dropped): void
    {
        if ($dropped > 0) {
            $this->line('경고: 이 사이트에 없는 '.$what.' '.$dropped.$unit.'의 참조를 비웠습니다.');
        }
    }

    /**
     * Looks at the file, reads the JSON, cleans it. On a failure: the exit code (already told why).
     */
    private function readConfig(string $file, PageSanitizer $sanitizer, string $page): SanitizeResult|int
    {
        if (! str_starts_with($file, '/') || ! is_file($file) || ! is_readable($file)) {
            $this->error('읽을 수 있는 절대경로 파일이 아닙니다.');

            return self::INVALID;
        }

        $size = filesize($file);

        if ($size === false || $size > PageEditor::MAX_BYTES) {
            $this->error('파일이 너무 큽니다(상한 '.PageEditor::MAX_BYTES.'바이트).');

            return self::FAILURE;
        }

        try {
            $doc = json_decode((string) file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            // the JSON error code only, not the exception's text
            $this->error('JSON 을 읽지 못했습니다(오류 코드 '.(int) $e->getCode().').');
            $this->line('결과: 쓰지 않음');

            return self::FAILURE;
        }

        // an old (schema 1) file is read as a layout of the page it goes into
        $result = $sanitizer->sanitize($doc, $page);

        foreach ($result->notes as $note) {
            $this->line('경고: '.$note);
        }

        if (! $result->ok || $result->config === null) {
            foreach ($result->errors as $error) {
                $this->error('오류: '.$error);
            }

            $this->line('결과: 쓰지 않음');

            return self::FAILURE;
        }

        return $result;
    }

    /**
     * (Makes the template if needed,) writes the draft (and publishes it) in one transaction of PageWriter; caches are
     * cleared after the commit. Of an exception only the class name is told.
     */
    private function write(BundleStore $bundles, PageWriter $writer, string $page, ?string $label, SanitizeResult $result): int
    {
        $publish = (bool) $this->option('publish');
        $created = null;
        // a new template only — when it cannot be made (limit, shape) nothing is written in that transaction
        $before = $label === null ? null : static function () use ($bundles, $page, $label, &$created): bool {
            $created = $bundles->create($page, $label, null);

            return $created === 'created' || $created === 'exists';
        };

        try {
            $revision = $writer->import($page, $result->config, $publish, null, $before);
        } catch (Throwable $e) {
            SafeLog::error('page import failed', $e);
            $this->error('쓰지 못했습니다(예외 '.SafeLog::shortName($e).').');
            $this->line('결과: 쓰지 않음');

            return self::FAILURE;
        }

        if ($revision === false) {
            $this->error($created === 'limit' ? '빌더 템플릿 상한('.BundleStore::MAX_BUNDLES.'개)에 닿아 만들지 않았습니다.' : '허용되지 않은 페이지 키입니다: '.$page);
            $this->line('결과: 쓰지 않음');

            return self::FAILURE;
        }

        if ($created === 'created') {
            $this->line('새 빌더 템플릿: '.$page);
        }

        $this->line('섹션: '.count($result->config['sections']).' / 블록: '.$result->blockCount().' / 경고: '.count($result->notes));
        $this->line($publish ? '결과: 초안 저장 + 발행(판 '.$revision.')' : '결과: 초안 저장');

        return self::SUCCESS;
    }
}
