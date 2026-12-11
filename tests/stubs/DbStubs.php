<?php

/*
 * For tests — in-memory DB and schema fakes, so PageStore (query builder only) and migration up/down run without the
 * framework. Declared only when the core and Laravel are absent. Imitates the DB::table() methods PageStore uses,
 * DB::transaction() (everything rolls back on an exception), the history column defaults (kind = publish, preset =
 * null — the additive migration's defaults) and injected write failures (G7bDb::$failInsert).
 */

namespace {
    final class G7bDb
    {
        /** @var array<string, list<array<string, mixed>>> */
        public static array $tables = [];

        /** @var array<string, int> */
        public static array $autoId = [];

        /** Inserting into this table throws (rollback tests) */
        public static ?string $failInsert = null;

        /** Number of queries that looked for template rows (`where('status', 'meta')`) — query count tests */
        public static int $metaLookups = 0;

        public static function reset(): void
        {
            self::$tables = ['builder_pages' => [], 'builder_page_history' => []];
            self::$autoId = [];
            self::$failInsert = null;
            self::$metaLookups = 0;
        }

        /** @param array<string, mixed> $row */
        public static function insert(string $table, array $row): int
        {
            if (self::$failInsert === $table) {
                throw new \RuntimeException('가짜 DB: 넣기 실패('.$table.')');
            }
            if ($table === 'builder_page_history') {
                $row += ['kind' => 'publish', 'preset' => null];
            }
            $id = self::$autoId[$table] = (self::$autoId[$table] ?? 0) + 1;
            self::$tables[$table][] = ['id' => $id] + $row;

            return $id;
        }
    }

    final class G7bDbPluck
    {
        public function __construct(private array $values) {}

        public function all(): array
        {
            return $this->values;
        }
    }

    final class G7bDbQuery
    {
        /** @var list<callable(array): bool> */
        private array $filters = [];

        private ?string $order = null;

        private ?int $limit = null;

        public function __construct(private string $table) {}

        public function where(string $col, mixed $value): self
        {
            if ($col === 'status' && $value === 'meta') {
                G7bDb::$metaLookups++;
            }
            $this->filters[] = static fn (array $r): bool => ($r[$col] ?? null) == $value;

            return $this;
        }

        public function whereIn(string $col, array $values): self
        {
            $this->filters[] = static fn (array $r): bool => in_array($r[$col] ?? null, $values, false);

            return $this;
        }

        public function orderByDesc(string $col): self
        {
            $this->order = $col;

            return $this;
        }

        public function limit(int $n): self
        {
            $this->limit = $n;

            return $this;
        }

        public function lockForUpdate(): self
        {
            return $this;
        }

        /** @return list<array<string, mixed>> */
        private function rows(): array
        {
            $rows = array_values(array_filter(G7bDb::$tables[$this->table] ?? [], fn (array $r): bool => array_reduce($this->filters, static fn (bool $ok, callable $f): bool => $ok && $f($r), true)));
            if ($this->order !== null) {
                $col = $this->order;
                usort($rows, static fn (array $a, array $b): int => ($b[$col] ?? 0) <=> ($a[$col] ?? 0));
            }

            return $this->limit === null ? $rows : array_slice($rows, 0, $this->limit);
        }

        private static function pick(array $row, array $cols): object
        {
            return (object) ($cols === [] ? $row : array_intersect_key($row, array_flip($cols)) + array_fill_keys($cols, null));
        }

        public function first(array $cols = []): ?object
        {
            $rows = $this->rows();

            return $rows === [] ? null : self::pick($rows[0], $cols);
        }

        /** @return list<object> */
        public function get(array $cols = []): array
        {
            return array_map(static fn (array $r): object => self::pick($r, $cols), $this->rows());
        }

        public function pluck(string $col): G7bDbPluck
        {
            return new G7bDbPluck(array_column($this->rows(), $col));
        }

        public function max(string $col): mixed
        {
            $v = array_column($this->rows(), $col);

            return $v === [] ? null : max($v);
        }

        public function count(): int
        {
            return count($this->rows());
        }

        public function insert(array $row): bool
        {
            G7bDb::insert($this->table, $row);

            return true;
        }

        public function insertGetId(array $row): int
        {
            return G7bDb::insert($this->table, $row);
        }

        public function update(array $values): int
        {
            $ids = array_column($this->rows(), 'id');
            foreach (G7bDb::$tables[$this->table] as $i => $r) {
                if (in_array($r['id'], $ids, true)) {
                    G7bDb::$tables[$this->table][$i] = $values + $r;
                }
            }

            return count($ids);
        }

        public function updateOrInsert(array $attrs, array $values): bool
        {
            foreach ($attrs as $k => $v) {
                $this->where($k, $v);
            }
            if ($this->rows() !== []) {
                $this->update($values);
            } else {
                G7bDb::insert($this->table, $attrs + $values);
            }

            return true;
        }

        public function delete(): int
        {
            $ids = array_column($this->rows(), 'id');
            G7bDb::$tables[$this->table] = array_values(array_filter(G7bDb::$tables[$this->table], static fn (array $r): bool => ! in_array($r['id'], $ids, true)));

            return count($ids);
        }
    }

    if (! function_exists('now')) {
        function now(): string
        {
            return '2026-11-27 12:00:00';
        }
    }
}

namespace Illuminate\Support\Facades {
    if (! class_exists(DB::class, false)) {
        final class DB
        {
            public static function table(string $name): \G7bDbQuery
            {
                return new \G7bDbQuery($name);
            }

            /** depth of the open transactions (for tests that check caches are not cleared before the commit) */
            public static int $depth = 0;

            /** callbacks for after the commit (called in order when the outer transaction commits, dropped on rollback) */
            public static array $afterCommit = [];

            public static function transaction(\Closure $fn): mixed
            {
                $tables = \G7bDb::$tables;
                $auto = \G7bDb::$autoId;
                self::$depth++;
                try {
                    $result = $fn();
                } catch (\Throwable $e) {
                    \G7bDb::$tables = $tables;
                    \G7bDb::$autoId = $auto;
                    if (self::$depth === 1) {
                        self::$afterCommit = [];
                    }
                    throw $e;
                } finally {
                    self::$depth--;
                }

                if (self::$depth === 0) {
                    $queued = self::$afterCommit;
                    self::$afterCommit = [];
                    foreach ($queued as $cb) {
                        $cb();
                    }
                }

                return $result;
            }

            /** as in Laravel — at once outside a transaction, after the outer commit inside one */
            public static function afterCommit(\Closure $fn): void
            {
                if (self::$depth === 0) {
                    $fn();

                    return;
                }
                self::$afterCommit[] = $fn;
            }

            public static function getDriverName(): string
            {
                return 'sqlite';
            }
        }
    }

    if (! class_exists(Schema::class, false)) {
        /** Schema fake — table name => column names */
        final class Schema
        {
            /** @var array<string, list<string>> */
            public static array $tables = [];

            public static function create(string $table, \Closure $fn): void
            {
                $bp = new \Illuminate\Database\Schema\Blueprint;
                $fn($bp);
                self::$tables[$table] = $bp->added;
            }

            public static function table(string $table, \Closure $fn): void
            {
                if (! isset(self::$tables[$table])) {
                    throw new \RuntimeException('가짜 스키마: 없는 표 '.$table);
                }
                $bp = new \Illuminate\Database\Schema\Blueprint;
                $fn($bp);
                self::$tables[$table] = array_values(array_diff([...self::$tables[$table], ...$bp->added], $bp->dropped));
            }

            public static function dropIfExists(string $table): void
            {
                unset(self::$tables[$table]);
            }

            public static function hasTable(string $table): bool
            {
                return isset(self::$tables[$table]);
            }

            public static function hasColumn(string $table, string $column): bool
            {
                return in_array($column, self::$tables[$table] ?? [], true);
            }
        }
    }
}

namespace Illuminate\Database\Schema {
    if (! class_exists(Blueprint::class, false)) {
        final class Blueprint
        {
            /** @var list<string> */
            public array $added = [];

            /** @var list<string> */
            public array $dropped = [];

            private const TYPES = ['string', 'unsignedInteger', 'unsignedSmallInteger', 'unsignedBigInteger', 'longText', 'timestamp', 'text', 'integer', 'boolean'];

            public function __call(string $method, array $args): mixed
            {
                if ($method === 'id') {
                    $this->added[] = 'id';
                } elseif ($method === 'timestamps') {
                    array_push($this->added, 'created_at', 'updated_at');
                } elseif (in_array($method, self::TYPES, true)) {
                    $this->added[] = (string) $args[0];
                } elseif ($method === 'dropColumn') {
                    $this->dropped = [...$this->dropped, ...(array) $args[0]];
                }

                return $this;
            }
        }
    }
}

namespace Illuminate\Database\Migrations {
    if (! class_exists(Migration::class, false)) {
        abstract class Migration {}
    }
}
