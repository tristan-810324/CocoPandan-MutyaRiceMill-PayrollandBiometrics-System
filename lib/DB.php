<?php
declare(strict_types=1);

/**
 * Thin wrapper around mysqli with prepared statements only.
 * Every query uses placeholders (?) so user input never reaches SQL text.
 */
final class DB
{
    private static ?mysqli $conn = null;
    private static int $txDepth = 0;

    public static function conn(): mysqli
    {
        if (self::$conn !== null) {
            return self::$conn;
        }
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $conn = mysqli_init();
        $conn->options(MYSQLI_OPT_INT_AND_FLOAT_NATIVE, 1);
        $conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, 10);
        $port = (int) (env('DB_PORT', '3306') ?? '3306');
        try {
            $conn->real_connect(
                (string) env('DB_HOST', 'localhost'),
                (string) env('DB_USERNAME', 'root'),
                (string) env('DB_PASSWORD', ''),
                (string) env('DB_NAME', 'mutya1'),
                $port
            );
        } catch (mysqli_sql_exception $e) {
            throw new RuntimeException('Database connection failed. Check DB_* values in .env and that MySQL is running. (' . $e->getMessage() . ')', 0, $e);
        }
        $conn->set_charset('utf8mb4');
        $conn->query("SET time_zone = '+08:00'");
        self::$conn = $conn;
        return $conn;
    }

    /** Runs a statement and returns the mysqli_stmt (already executed). */
    public static function run(string $sql, array $params = []): mysqli_stmt
    {
        $stmt = self::conn()->prepare($sql);
        if ($params) {
            $types = '';
            $values = [];
            foreach ($params as $p) {
                if (is_int($p) || is_bool($p)) {
                    $types .= 'i';
                    $values[] = (int) $p;
                } elseif (is_float($p)) {
                    $types .= 'd';
                    $values[] = $p;
                } elseif ($p === null) {
                    $types .= 's';
                    $values[] = null;
                } else {
                    $types .= 's';
                    $values[] = (string) $p;
                }
            }
            $stmt->bind_param($types, ...$values);
        }
        $stmt->execute();
        return $stmt;
    }

    public static function all(string $sql, array $params = []): array
    {
        $stmt = self::run($sql, $params);
        $result = $stmt->get_result();
        $rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
        $stmt->close();
        return $rows;
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $stmt = self::run($sql, $params);
        $result = $stmt->get_result();
        $row = $result ? $result->fetch_assoc() : null;
        $stmt->close();
        return $row ?: null;
    }

    /** First column of the first row (or null). */
    public static function value(string $sql, array $params = [])
    {
        $row = self::one($sql, $params);
        if ($row === null) {
            return null;
        }
        return reset($row);
    }

    /** First column of every row. */
    public static function column(string $sql, array $params = []): array
    {
        $out = [];
        foreach (self::all($sql, $params) as $row) {
            $out[] = reset($row);
        }
        return $out;
    }

    /** INSERT/UPDATE/DELETE: returns affected rows. */
    public static function exec(string $sql, array $params = []): int
    {
        $stmt = self::run($sql, $params);
        $affected = $stmt->affected_rows;
        $stmt->close();
        return (int) $affected;
    }

    /** INSERT: returns the new id. */
    public static function insert(string $sql, array $params = []): int
    {
        $stmt = self::run($sql, $params);
        $id = (int) $stmt->insert_id;
        $stmt->close();
        return $id;
    }

    /** "?, ?, ?" for IN lists. */
    public static function placeholders(int $count): string
    {
        return $count > 0 ? implode(', ', array_fill(0, $count, '?')) : 'NULL';
    }

    /**
     * Runs $fn inside a transaction. Nested calls join the outer transaction.
     * Rolls back and re-throws on any error.
     */
    public static function tx(callable $fn)
    {
        $conn = self::conn();
        if (self::$txDepth > 0) {
            self::$txDepth++;
            try {
                return $fn();
            } finally {
                self::$txDepth--;
            }
        }
        $conn->begin_transaction();
        self::$txDepth = 1;
        try {
            $result = $fn();
            $conn->commit();
            return $result;
        } catch (Throwable $e) {
            $conn->rollback();
            throw $e;
        } finally {
            self::$txDepth = 0;
        }
    }

    public static function inTransaction(): bool
    {
        return self::$txDepth > 0;
    }
}
