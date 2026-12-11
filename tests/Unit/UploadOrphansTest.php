<?php

require_once dirname(__DIR__).'/stubs/ConsoleStubs.php';

use Plugins\G7\Builder\Console\Commands\UploadOrphansCommand;
use Plugins\G7\Builder\Schema\IconRef;
use Plugins\G7\Builder\Schema\ImageRef;
use Plugins\G7\Builder\Store\RefUsage;
use Plugins\G7\Builder\Support\OrphanNames;
use Plugins\G7\Builder\Support\UploadOrphans;

/*
 * Leftover uploaded files — report only by default (nothing written), --apply takes away kinds 1–3 inside the
 * plugin's own storage categories only. Fake storage G7bFakeStorage comes from ImageUploadTest.php, g7b_cmd_exec from
 * PageCommandRunTest.php (both loaded first).
 */

/** @return array{0: G7bFakeStorage, 1: array<string, string>} storage and some names */
function g7b_orphan_storage(): array
{
    $s = new G7bFakeStorage;
    $whole = str_repeat('a', 32).'-2560x1440.webp';
    foreach (ImageRef::fileNames($whole) as $n) {
        $s->files['images/'.$n] = 'x';
    }
    $orphanBase = str_repeat('b', 32).'-2560x1440.webp';
    foreach (['-x', '-s1'] as $v) {
        $s->files['images/'.str_repeat('b', 32).'-2560x1440'.$v.'.webp'] = 'x';
    }
    $old = str_repeat('c', 32).'-5200x3000';
    foreach (['', '-x', '-s1'] as $v) {
        $s->files['images/'.$old.$v.'.webp'] = 'x';
    }
    $s->files['images/notes.txt'] = 'x';
    $s->files['images/.hidden'] = 'x';
    $s->files['image-index/'.str_repeat('d', 64).'.webp'] = '';
    $s->files['image-index/'.str_repeat('e', 64).'.'.str_repeat('a', 32).'-2560x1440.webp'] = '';
    $s->files['image-index/'.str_repeat('f', 64).'.'.$whole.'.ref'] = '';
    $s->files['icons/'.str_repeat('1', 32).'.png'] = 'x';
    $s->files['icons/'.str_repeat('2', 32).'.webp'] = 'x';

    return [$s, ['whole' => $whole, 'orphan' => $orphanBase, 'old' => $old.'.webp', 'icon_used' => str_repeat('1', 32).'.png', 'icon_free' => str_repeat('2', 32).'.webp']];
}

/**
 * Usage stand-ins: the names given are current, the rest unused. Files were last changed an hour ago unless `$modified`
 * says otherwise (category, name → unix time or null).
 */
function g7b_orphans(G7bFakeStorage $s, array $current = [], ?Closure $modified = null): UploadOrphans
{
    $use = static fn (array $names): array => array_combine($names, array_map(static fn (string $n): string => in_array($n, $current, true) ? RefUsage::CURRENT : RefUsage::UNUSED, $names));

    return new UploadOrphans($s, static fn (array $names, callable $collect): array => $use($names), static fn (array $names): array => $use($names),
        $modified ?? static fn (string $category, string $name): ?int => time() - 3600);
}

T::case('leftover uploads, scan: the four kinds, unknown names left out, nothing written', function (): void {
    [$s, $n] = g7b_orphan_storage();
    $before = $s->files;
    $scan = g7b_orphans($s, [$n['icon_used']])->scan();
    T::same([['base' => $n['orphan'], 'files' => [str_repeat('b', 32).'-2560x1440-s1.webp', str_repeat('b', 32).'-2560x1440-x.webp'], 'usage' => 'unused']], $scan['no_base'], '① copies without their 1280 copy');
    T::same([$n['old']], array_column($scan['old_name'], 'base'), '② old-rule image grouped by its old base name');
    T::same(3, count($scan['old_name'][0]['files'] ?? []), '② all its files');
    T::same(2, count($scan['old_index']), '③ entries not ending in .ref');
    T::same([$n['whole']], $scan['unused_images'], '④ whole image no layout names');
    T::same([$n['icon_free']], $scan['unused_icons'], '④ unused icon only');
    T::same(1, $scan['unknown'], 'a file of no known shape is counted, not grouped (a dot name is not even listed)');
    T::same($before, $s->files, 'scan writes nothing');
    T::same([], array_values(array_filter($s->log, static fn (string $l): bool => str_starts_with($l, 'put:') || str_starts_with($l, 'delete:'))), 'no put or delete call');
});

T::case('leftover uploads, apply: kinds 1–3 only, inside the plugin categories, groups checked again', function (): void {
    [$s, $n] = g7b_orphan_storage();
    $o = g7b_orphans($s);
    $done = $o->apply($o->scan());
    T::same(['deleted' => 7, 'failed' => 0, 'skipped' => 0], $done, '2 copies + 3 old files + 2 old entries');
    T::true($s->exists('images', $n['whole']), 'whole image kept (kind 4 is a report only)');
    T::same(11, count(array_filter(array_keys($s->files), static fn (string $k): bool => str_starts_with($k, 'images/'.str_repeat('a', 32)))), 'all copies of the whole image kept');
    T::true($s->exists('icons', $n['icon_free']), 'unused icon kept');
    T::same(1, count(array_filter(array_keys($s->files), static fn (string $k): bool => str_starts_with($k, 'image-index/'))), 'only the .ref entry left');
    T::true($s->exists('images', 'notes.txt') && $s->exists('images', '.hidden'), 'unknown and dot names kept');
    T::same([], array_values(array_filter($s->log, static fn (string $l): bool => str_starts_with($l, 'put:'))), 'nothing written');
});

T::case('leftover uploads, apply: a group a layout names, or whose state changed, is left alone', function (): void {
    [$s, $n] = g7b_orphan_storage();
    $scan = g7b_orphans($s, [$n['orphan'], $n['old']])->scan();
    T::same(['deleted' => 2, 'failed' => 0, 'skipped' => 2], g7b_orphans($s)->apply($scan), 'named groups skipped, old entries deleted');
    [$s2, $n2] = g7b_orphan_storage();
    $o2 = g7b_orphans($s2);
    $scan2 = $o2->scan();
    // the 1280 copy of the orphan group shows up before apply (e.g. written again by hand)
    $s2->files['images/'.$n2['orphan']] = 'x';
    $done = $o2->apply($scan2);
    T::same(1, $done['skipped'], 'state changed since the scan: skipped');
    T::true($s2->exists('images', str_repeat('b', 32).'-2560x1440-x.webp'), 'its copies kept');
});

T::case('leftover uploads, apply: usage is decided again for each group right before it is deleted', function (): void {
    [$s, $n] = g7b_orphan_storage();
    $scan = g7b_orphans($s)->scan();
    // a layout starts naming both groups after the scan
    $done = g7b_orphans($s, [$n['orphan'], $n['old']])->apply($scan);
    T::same(['deleted' => 2, 'failed' => 0, 'skipped' => 2], $done, 'groups named since the scan are skipped, old entries deleted');
    T::true($s->exists('images', str_repeat('b', 32).'-2560x1440-x.webp'), 'kind 1 copies kept');
    T::true($s->exists('images', $n['old']), 'kind 2 files kept');
});

T::case('leftover uploads, apply: a kind 1 group changed in the last 10 minutes (an upload may be writing it) is left alone', function (): void {
    [$s, $n] = g7b_orphan_storage();
    $fresh = static fn (string $category, string $name): ?int => str_starts_with($name, str_repeat('b', 32)) ? time() - 30 : time() - 3600;
    $o = g7b_orphans($s, [], $fresh);
    $done = $o->apply($o->scan());
    T::same(['deleted' => 5, 'failed' => 0, 'skipped' => 1], $done, 'the fresh group is skipped, the rest go');
    T::true($s->exists('images', str_repeat('b', 32).'-2560x1440-s1.webp'), 'its copies kept');
    [$s2] = g7b_orphan_storage();
    $o2 = g7b_orphans($s2, [], static fn (string $category, string $name): ?int => null);
    T::same(1, $o2->apply($o2->scan())['skipped'], 'unknown change time counts as fresh');
    T::same(UploadOrphans::RECENT_SECONDS, 600, 'ten minutes');
});

T::case('leftover uploads, deletable: plain names of the right group only (no path, no leading dot, no other image)', function (): void {
    $b = str_repeat('b', 32).'-2560x1440.webp';
    T::same(true, OrphanNames::deletable(str_repeat('b', 32).'-2560x1440-x.webp', UploadOrphans::NO_BASE, $b), 'a copy of the group');
    foreach (['../'.str_repeat('b', 32).'-2560x1440-x.webp', 'sub/'.str_repeat('b', 32).'-2560x1440-x.webp', '.'.str_repeat('b', 32).'-2560x1440-x.webp',
        str_repeat('b', 32).'-2560x1440-x.webp/..', $b, str_repeat('9', 32).'-2560x1440-x.webp', '/etc/passwd', 'a\\b.webp'] as $bad) {
        T::same(false, OrphanNames::deletable($bad, UploadOrphans::NO_BASE, $b), 'refused: '.$bad);
    }
    $old = str_repeat('c', 32).'-5200x3000.webp';
    T::same(true, OrphanNames::deletable(str_repeat('c', 32).'-5200x3000-s1.webp', UploadOrphans::OLD_NAME, $old), 'old-rule copy');
    T::same(false, OrphanNames::deletable(str_repeat('c', 32).'-1280x720.webp', UploadOrphans::OLD_NAME, str_repeat('c', 32).'-1280x720.webp'), 'a current name is never an old one');
    T::same(false, OrphanNames::deletable(str_repeat('f', 64).'.x.ref', UploadOrphans::OLD_INDEX), 'a current index entry is kept');
    T::same(false, OrphanNames::deletable('../'.str_repeat('f', 64).'.webp', UploadOrphans::OLD_INDEX), 'index: no path');
});

T::case('leftover uploads, command: report by default (no hash printed), --apply runs, old references found', function (): void {
    [$s, $n] = g7b_orphan_storage();
    [$rc, $cmd] = g7b_cmd_exec(new UploadOrphansCommand, [], g7b_orphans($s));
    T::same(UploadOrphansCommand::SUCCESS, $rc, 'report: success');
    $text = implode("\n", $cmd->g7bMessages);
    T::true(str_contains($text, '③ 옛 꼴 색인 줄: 2'), 'old entries counted');
    T::same(false, str_contains($text, str_repeat('d', 64)) || str_contains($text, str_repeat('e', 64)), 'no index hash printed');
    T::true(str_contains($text, '결과: 쓰지 않음'), 'report: nothing written');
    T::same(0, count(array_filter($s->log, static fn (string $l): bool => str_starts_with($l, 'delete:'))), 'report: no delete');
    [$rc2, $cmd2] = g7b_cmd_exec(new UploadOrphansCommand, ['apply' => true], g7b_orphans($s));
    T::same(UploadOrphansCommand::SUCCESS, $rc2, 'apply: success');
    T::true(str_contains(implode("\n", $cmd2->g7bMessages), '결과: 지운 파일 7'), 'apply: count');
    [$s3, $n3] = g7b_orphan_storage();
    [, $cmd3] = g7b_cmd_exec(new UploadOrphansCommand, [], g7b_orphans($s3, [$n3['orphan']]));
    T::true(in_array('line:   '.$n3['orphan'].' — 파일 2 (발행본·초안·프리셋에서 씀 — 지우지 않음)', $cmd3->g7bMessages, true), 'a group still named: where, in words');
    $layout = ['sections' => [['x' => ImageRef::PREFIX.$n['old'], 'y' => ImageRef::PREFIX.str_repeat('c', 32).'-5200x3000-s1.webp', 'z' => ImageRef::PREFIX.$n['whole']]]];
    T::same([$n['old']], OrphanNames::collectOld($layout), 'old references: base names only, not current names');
    T::same(IconRef::PREFIX, '/api/plugins/g7-builder/icons/', 'icon prefix');
});

T::case('leftover uploads, registration: command registered, store service gets the plugin storage', function (): void {
    $prov = (string) file_get_contents(dirname(__DIR__, 2).'/src/Providers/BuilderServiceProvider.php');
    T::true(str_contains($prov, 'UploadOrphansCommand::class,'), 'command registered');
    T::true((bool) preg_match('/\$storageServices = \[[^\]]*UploadOrphans::class,/s', $prov), 'plugin storage for UploadOrphans');
});
