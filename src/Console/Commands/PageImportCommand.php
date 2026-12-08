<?php

namespace Plugins\G7\Builder\Console\Commands;

use Illuminate\Console\Command;
use Plugins\G7\Builder\Schema\ImageRef;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Schema\SanitizeResult;
use Plugins\G7\Builder\Store\BundleStore;
use Plugins\G7\Builder\Support\BundleLabel;
use Plugins\G7\Builder\Support\ImageFiles;
use Plugins\G7\Builder\Support\PageKeys;
use Plugins\G7\Builder\Support\PageWriter;
use Plugins\G7\Builder\Support\SafeLog;
use Throwable;

/**
 * 구성 JSON 파일을 검증·정제해 초안으로 넣는다. `--publish` 면 게시까지 한다(개발·이전용).
 *
 *   php artisan g7-builder:page-import <파일 절대경로> --page=home [--publish]
 *   php artisan g7-builder:page-import <파일 절대경로> --page=embed-<이름> [--label=<표시 이름>] [--publish]
 *
 * 검증에 실패하면 아무것도 쓰지 않는다. 출력에는 건수·경고·오류만 적고 구성 내용은 적지 않는다.
 * 묶음 키는 묶음이 없으면 정제가 끝난 뒤 같은 트랜잭션에서 만든다(상한 50 — 관리자 「만들기」와 같은 검사, 표시 이름은 `--label` 또는 이름).
 * 있는 묶음의 이름·표시 이름은 바꾸지 않는다(키는 `--page` 에서만 정해진다 — 파일 안의 키·이름 칸은 정제기가 버린다).
 */
class PageImportCommand extends Command
{
    /** 파일 크기 상한(바이트) */
    public const MAX_BYTES = 1048576;

    protected $signature = 'g7-builder:page-import
        {file : 구성 JSON 파일 절대경로}
        {--page=home : 페이지 키(home 또는 embed-<이름>)}
        {--label= : 빌더 템플릿을 새로 만들 때의 표시 이름(없으면 이름)}
        {--publish : 초안을 넣은 뒤 발행까지 한다}';

    protected $description = '빌더 구성 JSON 을 검증·정제해 초안으로 넣습니다(--publish 면 발행까지).';

    public function handle(PageSanitizer $sanitizer, PageWriter $writer, BundleStore $bundles, ?ImageFiles $images = null): int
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

        // a file from another site may point at uploaded images this site does not have: those references are emptied
        // (the address, if any, is used instead) and only their number is told
        if ($images !== null && $result->config !== null) {
            try {
                $kept = ImageRef::dropMissing($result->config, $images->exists(...));
            } catch (Throwable $e) {
                SafeLog::error('page import failed', $e);
                $this->error('올린 이미지를 확인하지 못했습니다(예외 '.SafeLog::shortName($e).').');
                $this->line('결과: 쓰지 않음');

                return self::FAILURE;
            }

            $dropped = count(ImageRef::collect($result->config)) - count(ImageRef::collect($kept));

            if ($dropped > 0 && is_array($kept)) {
                $this->line('경고: 이 사이트에 없는 올린 이미지 '.$dropped.'장의 참조를 비웠습니다.');
                $result = SanitizeResult::ok($kept, $result->notes);
            }
        }

        return $this->write($bundles, $writer, $page, $label, $result);
    }

    /**
     * 파일 확인 → JSON 읽기 → 정제. 실패면 종료 코드(안내는 이미 냈다).
     */
    private function readConfig(string $file, PageSanitizer $sanitizer, string $page): SanitizeResult|int
    {
        if (! str_starts_with($file, '/') || ! is_file($file) || ! is_readable($file)) {
            $this->error('읽을 수 있는 절대경로 파일이 아닙니다.');

            return self::INVALID;
        }

        $size = filesize($file);

        if ($size === false || $size > self::MAX_BYTES) {
            $this->error('파일이 너무 큽니다(상한 '.self::MAX_BYTES.'바이트).');

            return self::FAILURE;
        }

        try {
            $doc = json_decode((string) file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            // 1e-3(4-4): 예외 메시지 대신 JSON 오류 코드만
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
     * (필요하면 묶음 만들기 →) 초안 넣기(→ 게시) — PageWriter 의 한 트랜잭션, 캐시 무효화는 커밋 뒤(0.6.3 과 같은 순서).
     * 쓰기 예외는 클래스 이름만 안내한다.
     */
    private function write(BundleStore $bundles, PageWriter $writer, string $page, ?string $label, SanitizeResult $result): int
    {
        $publish = (bool) $this->option('publish');
        $created = null;
        // 새 묶음만 — 만들기가 막히면(상한·형식) 같은 트랜잭션에서 아무것도 쓰지 않는다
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
