<?php

/*
 * 1d-2(명령서 4-6) 시험용 — 메모리 DB·스키마 가짜. PageStore(쿼리 빌더만 씀)와 마이그레이션 up/down 을 프레임워크 없이 돌린다.
 * 코어·Laravel 이 없을 때만 선언한다. 흉내 내는 것: DB::table() 의 PageStore 가 쓰는 메서드, DB::transaction()(예외면 전부 되돌림),
 * 이력 표 칸 기본값(kind = publish, preset = null — 추가형 마이그레이션의 기본값), 쓰기 실패 주입(G7bDb::$failInsert).
 */

namespace {
    final class G7bDb
    {
        /** @var array<string, list<array<string, mixed>>> */
        public static array $tables = [];

        /** @var array<string, int> */
        public static array $autoId = [];

        /** 이 표에 넣으려 하면 예외(트랜잭션 되돌림 시험) */
        public static ?string $failInsert = null;

        /** 1e-3(4-2): 잠금(lockForUpdate) 순간에 한 번 부른다 — 잠그기 직전에 다른 쓰기가 끝난 상황을 만든다 */
        public static ?\Closure $onLock = null;

        /** 1e-3(4-2): 잠금을 건 표 이름 기록 */
        public static array $locks = [];

        public static function reset(): void
        {
            self::$tables = ['builder_pages' => [], 'builder_page_history' => []];
            self::$autoId = [];
            self::$failInsert = null;
            self::$onLock = null;
            self::$locks = [];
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
            G7bDb::$locks[] = $this->table;
            if (G7bDb::$onLock !== null) {
                $hook = G7bDb::$onLock;
                G7bDb::$onLock = null;
                $hook($this->table);
            }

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

            /** 2a: 지금 열린 트랜잭션 깊이(커밋 전에 캐시를 비우는지 보는 시험용) */
            public static int $depth = 0;

            /** 2b: 커밋 뒤에 부를 것(바깥 트랜잭션이 커밋되면 차례로 부르고, 되돌리면 버린다) */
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

            /** 2b: Laravel 과 같이 — 트랜잭션 밖이면 바로, 안이면 바깥 커밋 뒤 */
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
        /** 스키마 가짜 — 표 이름 => 칸 이름 목록 */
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
