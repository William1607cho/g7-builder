<?php

namespace Plugins\G7\Builder\Console\Commands;

use Illuminate\Console\Command;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Support\PageKeys;
use Plugins\G7\Builder\Support\PageWriter;

/**
 * 구성 JSON 파일을 검증·정제해 초안으로 넣는다. `--publish` 면 게시까지 한다(개발·이전용).
 *
 *   php artisan g7-builder:page-import <파일 절대경로> --page=home [--publish]
 *
 * 검증에 실패하면 아무것도 쓰지 않는다. 출력에는 건수·경고·오류만 적고 구성 내용은 적지 않는다.
 */
class PageImportCommand extends Command
{
    /** 파일 크기 상한(바이트) */
    public const MAX_BYTES = 1048576;

    protected $signature = 'g7-builder:page-import
        {file : 구성 JSON 파일 절대경로}
        {--page=home : 페이지 키}
        {--publish : 초안을 넣은 뒤 게시까지 한다}';

    protected $description = '빌더 구성 JSON 을 검증·정제해 초안으로 넣습니다(--publish 면 게시까지).';

    public function handle(PageSanitizer $sanitizer, PageWriter $writer): int
    {
        $page = (string) $this->option('page');
        $file = (string) $this->argument('file');

        if (! PageKeys::isAllowed($page)) {
            $this->error('허용되지 않은 페이지 키입니다: '.$page);

            return self::INVALID;
        }

        if (! str_starts_with($file, '/') || ! is_file($file) || ! is_readable($file)) {
            $this->error('읽을 수 있는 절대경로 파일이 아닙니다.');

            return self::INVALID;
        }

        $size = filesize($file);

        if ($size === false || $size > self::MAX_BYTES) {
            $this->error('파일이 너무 큽니다(상한 '.self::MAX_BYTES.'바이트).');

            return self::FAILURE;
        }

        $raw = (string) file_get_contents($file);

        try {
            $doc = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            // 1e-3(4-4): 예외 메시지 대신 JSON 오류 코드만
            $this->error('JSON 을 읽지 못했습니다(오류 코드 '.(int) $e->getCode().').');
            $this->line('결과: 쓰지 않음');

            return self::FAILURE;
        }

        $result = $sanitizer->sanitize($doc);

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

        $publish = (bool) $this->option('publish');
        $revision = $writer->import($page, $result->config, $publish, null);

        $this->line('섹션: '.count($result->config['sections']).' / 블록: '.$result->blockCount().' / 경고: '.count($result->notes));
        $this->line($publish ? '결과: 초안 저장 + 게시(판 '.$revision.')' : '결과: 초안 저장');

        return self::SUCCESS;
    }
}
