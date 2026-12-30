<?php

declare(strict_types=1);

use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Repository\PermissionRepository;
use Programmerkeren\AbsensiOnline\Repository\SettingRepository;
use Programmerkeren\AbsensiOnline\Repository\UserRepository;
use Programmerkeren\AbsensiOnline\Service\PermissionService;
use Programmerkeren\AbsensiOnline\Service\SettingService;

if (!function_exists("ensureColumn")) {
    function ensureColumn(PDO $pdo, string $table, string $column, string $definition): bool
    {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?"
        );
        $stmt->execute([$table, $column]);
        if ((int) $stmt->fetchColumn() === 0) {
            $pdo->exec("ALTER TABLE `" . $table . "` ADD COLUMN `" . $column . "` " . $definition);

            return true;
        }

        return false;
    }
}

if (!function_exists("dropColumn")) {
    function dropColumn(PDO $pdo, string $table, string $column): void
    {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?"
        );
        $stmt->execute([$table, $column]);
        if ((int) $stmt->fetchColumn() > 0) {
            $pdo->exec("ALTER TABLE `" . $table . "` DROP COLUMN `" . $column . "`");
        }
    }
}

if (!function_exists("ensureIndex")) {
    function ensureIndex(PDO $pdo, string $table, string $index, string $definition): void
    {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?"
        );
        $stmt->execute([$table, $index]);
        if ((int) $stmt->fetchColumn() === 0) {
            $pdo->exec("ALTER TABLE `" . $table . "` ADD " . $definition);
        }
    }
}

if (!function_exists("ensureForeignKey")) {
    function ensureForeignKey(PDO $pdo, string $table, string $constraint, string $definition): void
    {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ? AND CONSTRAINT_TYPE = 'FOREIGN KEY'"
        );
        $stmt->execute([$table, $constraint]);
        if ((int) $stmt->fetchColumn() === 0) {
            $pdo->exec("ALTER TABLE `" . $table . "` ADD CONSTRAINT `" . $constraint . "` " . $definition);
        }
    }
}

if (!function_exists("migrateSchema")) {
    function migrateSchema(PDO $pdo): void
    {
        $statements = [
            "CREATE TABLE IF NOT EXISTS users (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                name VARCHAR(100) NOT NULL,
                email VARCHAR(254) NOT NULL,
                password VARCHAR(255) NOT NULL,
                role ENUM('superadmin','admin','user') NOT NULL DEFAULT 'user',
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_users_email (email)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS sessions (
                id CHAR(64) NOT NULL,
                user_id INT UNSIGNED NOT NULL,
                expires_at INT NOT NULL,
                csrf_token CHAR(64) NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_sessions_user (user_id),
                KEY idx_sessions_expires (expires_at),
                CONSTRAINT fk_sessions_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS api_clients (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                name VARCHAR(120) NOT NULL,
                description VARCHAR(255) NOT NULL DEFAULT '',
                token_hash CHAR(64) NOT NULL,
                scopes TEXT NOT NULL,
                expires_at BIGINT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                user_id INT UNSIGNED NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_api_clients_token_hash (token_hash),
                KEY idx_api_clients_user (user_id),
                CONSTRAINT fk_api_clients_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS permissions (
                permission_key VARCHAR(100) NOT NULL,
                module VARCHAR(50) NOT NULL,
                name VARCHAR(120) NOT NULL,
                PRIMARY KEY (permission_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS role_permissions (
                role VARCHAR(20) NOT NULL,
                permission_key VARCHAR(100) NOT NULL,
                PRIMARY KEY (role, permission_key),
                CONSTRAINT fk_role_permissions_permission FOREIGN KEY (permission_key)
                    REFERENCES permissions (permission_key) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS app_settings (
                setting_key VARCHAR(100) NOT NULL,
                setting_value TEXT NOT NULL,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (setting_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS login_attempts (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                scope VARCHAR(20) NOT NULL,
                attempt_key VARCHAR(190) NOT NULL,
                attempts INT UNSIGNED NOT NULL DEFAULT 1,
                first_attempt_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                last_attempt_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                locked_until DATETIME NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_login_attempts_scope_key (scope, attempt_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS divisions (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                name VARCHAR(80) NOT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_divisions_name (name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS employees (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NULL,
                division_id INT UNSIGNED NULL,
                nip VARCHAR(30) NULL,
                name VARCHAR(100) NOT NULL,
                category ENUM('tetap','kontrak','harian') NOT NULL DEFAULT 'harian',
                position VARCHAR(100) NULL,
                phone VARCHAR(30) NULL,
                join_date DATE NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                is_dummy TINYINT(1) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_employees_user (user_id),
                UNIQUE KEY uq_employees_nip (nip),
                KEY idx_employees_division (division_id),
                CONSTRAINT fk_employees_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL,
                CONSTRAINT fk_employees_division FOREIGN KEY (division_id) REFERENCES divisions (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS daily_wages (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                employee_id INT UNSIGNED NULL,
                amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                effective_from DATE NOT NULL,
                effective_to DATE NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_by INT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_daily_wages_employee (employee_id, is_active, effective_from),
                CONSTRAINT fk_daily_wages_employee FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE CASCADE,
                CONSTRAINT fk_daily_wages_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS attendances (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                employee_id INT UNSIGNED NOT NULL,
                attendance_date DATE NOT NULL,
                shift VARCHAR(20) NOT NULL DEFAULT 'non_shift',
                clock_in_at DATETIME NULL,
                clock_out_at DATETIME NULL,
                clock_in_lat DECIMAL(10,7) NULL,
                clock_in_lng DECIMAL(10,7) NULL,
                clock_out_lat DECIMAL(10,7) NULL,
                clock_out_lng DECIMAL(10,7) NULL,
                clock_in_distance_m INT NULL,
                clock_out_distance_m INT NULL,
                clock_in_photo VARCHAR(255) NULL,
                clock_out_photo VARCHAR(255) NULL,
                clock_in_cloud_at DATETIME NULL,
                clock_out_cloud_at DATETIME NULL,
                status ENUM('hadir','terlambat','cuti','izin','sakit','alpha') NOT NULL DEFAULT 'hadir',
                notes VARCHAR(255) NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_attendances_employee_date (employee_id, attendance_date),
                KEY idx_attendances_date (attendance_date),
                CONSTRAINT fk_attendances_employee FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS attendance_revisions (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                employee_id INT UNSIGNED NOT NULL,
                attendance_id INT UNSIGNED NULL,
                attendance_date DATE NOT NULL,
                shift VARCHAR(20) NOT NULL DEFAULT 'non_shift',
                clock_in_at DATETIME NOT NULL,
                clock_out_at DATETIME NOT NULL,
                previous_clock_in_at DATETIME NULL,
                previous_clock_out_at DATETIME NULL,
                previous_shift VARCHAR(20) NULL,
                previous_status VARCHAR(20) NULL,
                reason VARCHAR(500) NOT NULL,
                status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
                reviewed_by INT UNSIGNED NULL,
                reviewed_at DATETIME NULL,
                review_note VARCHAR(500) NULL,
                result_seen_at DATETIME NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_attendance_revisions_employee_date (employee_id, attendance_date),
                KEY idx_attendance_revisions_status (status),
                KEY idx_attendance_revisions_attendance (attendance_id),
                CONSTRAINT fk_attendance_revisions_employee FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE CASCADE,
                CONSTRAINT fk_attendance_revisions_attendance FOREIGN KEY (attendance_id) REFERENCES attendances (id) ON DELETE SET NULL,
                CONSTRAINT fk_attendance_revisions_reviewer FOREIGN KEY (reviewed_by) REFERENCES users (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS leave_requests (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                employee_id INT UNSIGNED NOT NULL,
                type ENUM('cuti','izin','sakit') NOT NULL,
                start_date DATE NOT NULL,
                end_date DATE NOT NULL,
                reason VARCHAR(500) NOT NULL,
                attachment VARCHAR(255) NULL,
                status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
                reviewed_by INT UNSIGNED NULL,
                reviewed_at DATETIME NULL,
                review_note VARCHAR(500) NULL,
                result_seen_at DATETIME NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_leave_requests_employee (employee_id, start_date),
                KEY idx_leave_requests_status (status),
                CONSTRAINT fk_leave_requests_employee FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE CASCADE,
                CONSTRAINT fk_leave_requests_reviewer FOREIGN KEY (reviewed_by) REFERENCES users (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS overtime_requests (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                employee_id INT UNSIGNED NOT NULL,
                overtime_date DATE NOT NULL,
                start_time TIME NOT NULL,
                end_time TIME NOT NULL,
                duration_minutes INT NOT NULL DEFAULT 0,
                description VARCHAR(500) NOT NULL,
                status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
                reviewed_by INT UNSIGNED NULL,
                reviewed_at DATETIME NULL,
                review_note VARCHAR(255) NULL,
                result_seen_at DATETIME NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_overtime_requests_employee (employee_id, overtime_date),
                KEY idx_overtime_requests_status (status),
                CONSTRAINT fk_overtime_requests_employee FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE CASCADE,
                CONSTRAINT fk_overtime_requests_reviewer FOREIGN KEY (reviewed_by) REFERENCES users (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS payroll_periods (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                start_date DATE NOT NULL,
                end_date DATE NOT NULL,
                status ENUM('draft','final') NOT NULL DEFAULT 'draft',
                generated_at DATETIME NULL,
                generated_by INT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_payroll_periods_range (start_date, end_date),
                CONSTRAINT fk_payroll_periods_generator FOREIGN KEY (generated_by) REFERENCES users (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS daily_payslips (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                period_id INT UNSIGNED NOT NULL,
                employee_id INT UNSIGNED NOT NULL,
                employee_name VARCHAR(100) NOT NULL,
                employee_code VARCHAR(30) NULL,
                category VARCHAR(20) NOT NULL DEFAULT 'harian',
                daily_wage DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                days_present INT NOT NULL DEFAULT 0,
                base_total DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                overtime_minutes INT NOT NULL DEFAULT 0,
                overtime_total DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                deduction DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                take_home_pay DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                details LONGTEXT NULL,
                seen_at DATETIME NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_daily_payslips_period_employee (period_id, employee_id),
                KEY idx_daily_payslips_employee (employee_id),
                CONSTRAINT fk_daily_payslips_period FOREIGN KEY (period_id) REFERENCES payroll_periods (id) ON DELETE CASCADE,
                CONSTRAINT fk_daily_payslips_employee FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ];

        foreach ($statements as $sql) {
            $pdo->exec($sql);
        }

        // Kolom yang ditambahkan setelah rilis awal (upgrade aman untuk instalasi lama).
        ensureColumn($pdo, "api_clients", "description", "VARCHAR(255) NOT NULL DEFAULT '' AFTER name");
        ensureColumn($pdo, "api_clients", "scopes", "TEXT NULL AFTER token_hash");
        ensureColumn($pdo, "employees", "division_id", "INT UNSIGNED NULL AFTER user_id");
        ensureColumn($pdo, "employees", "is_dummy", "TINYINT(1) NOT NULL DEFAULT 0 AFTER is_active");
        ensureIndex($pdo, "employees", "idx_employees_division", "KEY idx_employees_division (division_id)");
        ensureForeignKey($pdo, "employees", "fk_employees_division", "FOREIGN KEY (division_id) REFERENCES divisions (id) ON DELETE SET NULL");
        ensureColumn($pdo, "attendances", "clock_out_photo", "VARCHAR(255) NULL AFTER clock_out_distance_m");
        ensureColumn($pdo, "attendances", "clock_in_cloud_at", "DATETIME NULL AFTER clock_out_photo");
        ensureColumn($pdo, "attendances", "clock_out_cloud_at", "DATETIME NULL AFTER clock_in_cloud_at");
        ensureColumn($pdo, "attendances", "shift", "VARCHAR(20) NOT NULL DEFAULT 'non_shift' AFTER attendance_date");
        ensureColumn($pdo, "daily_payslips", "details", "LONGTEXT NULL AFTER take_home_pay");
        if (ensureColumn($pdo, "leave_requests", "result_seen_at", "DATETIME NULL AFTER review_note")) {
            $pdo->exec("UPDATE leave_requests SET result_seen_at = COALESCE(reviewed_at, NOW())
                WHERE status IN ('approved','rejected') AND result_seen_at IS NULL");
        }
        if (ensureColumn($pdo, "overtime_requests", "result_seen_at", "DATETIME NULL AFTER review_note")) {
            $pdo->exec("UPDATE overtime_requests SET result_seen_at = COALESCE(reviewed_at, NOW())
                WHERE status IN ('approved','rejected') AND result_seen_at IS NULL");
        }
        if (ensureColumn($pdo, "daily_payslips", "seen_at", "DATETIME NULL AFTER details")) {
            $pdo->exec("UPDATE daily_payslips d JOIN payroll_periods p ON p.id = d.period_id
                SET d.seen_at = NOW() WHERE p.status = 'final' AND d.seen_at IS NULL");
        }

        // Hapus fitur verifikasi/template wajah (migrasi upgrade aman & idempotent).
        dropColumn($pdo, "employees", "face_descriptor");
        dropColumn($pdo, "employees", "face_photo");
        dropColumn($pdo, "attendances", "clock_in_face_score");
        dropColumn($pdo, "attendances", "clock_out_face_score");
        $pdo->exec("DELETE FROM app_settings WHERE setting_key = 'face_match_threshold'");
    }
}

if (!function_exists("seedMasterData")) {
    function seedMasterData(PDO $pdo): void
    {
        $settings = new SettingRepository($pdo);
        foreach (SettingService::DEFAULTS as $key => $value) {
            if (!$settings->has($key)) {
                $settings->set($key, $value);
            }
        }
        if (!$settings->has("backup_auto_enabled")) {
            $settings->set("backup_auto_enabled", "1");
        }
        if (!$settings->has("backup_last_run")) {
            $settings->set("backup_last_run", "0");
        }

        if ((int) $pdo->query("SELECT COUNT(*) FROM divisions")->fetchColumn() === 0) {
            $insert = $pdo->prepare("INSERT INTO divisions (name, is_active) VALUES (?, 1)");
            foreach (["Umum", "Keuangan", "Produksi", "Logistik"] as $name) {
                $insert->execute([$name]);
            }
        }
    }
}

if (!function_exists("backfillEmployeesForUsers")) {
    function backfillEmployeesForUsers(PDO $pdo): int
    {
        $divisionId = (int) ($pdo->query("SELECT id FROM divisions ORDER BY (name = 'Umum') DESC, id ASC LIMIT 1")->fetchColumn() ?: 0);
        if ($divisionId === 0) {
            $pdo->exec("INSERT INTO divisions (name, is_active) VALUES ('Umum', 1)");
            $divisionId = (int) $pdo->lastInsertId();
        }

        $users = $pdo->query(
            "SELECT u.id, u.name, u.is_active FROM users u
             LEFT JOIN employees e ON e.user_id = u.id
             WHERE e.id IS NULL ORDER BY u.id ASC"
        )->fetchAll();

        $nipTaken = $pdo->prepare("SELECT COUNT(*) FROM employees WHERE nip = ?");
        $insert = $pdo->prepare(
            "INSERT INTO employees (user_id, division_id, nip, name, category, is_active, is_dummy)
             VALUES (?, ?, ?, ?, 'harian', ?, 0)"
        );

        $created = 0;
        foreach ($users as $account) {
            $userId = (int) $account["id"];
            $nip = "USR-" . str_pad((string) $userId, 5, "0", STR_PAD_LEFT);
            $suffix = 1;
            while (true) {
                $nipTaken->execute([$nip]);
                if ((int) $nipTaken->fetchColumn() === 0) {
                    break;
                }
                $nip = "USR-" . $userId . "-" . $suffix;
                $suffix++;
            }

            $insert->execute([
                $userId,
                $divisionId,
                $nip,
                $account["name"],
                !empty($account["is_active"]) ? 1 : 0,
            ]);
            $created++;
        }

        return $created;
    }
}

if (!function_exists("seedPermissions")) {
    function seedPermissions(PDO $pdo): void
    {
        (new PermissionService($pdo))->ensureSeeded(APP_VERSION);
    }
}

if (!function_exists("seedAdminUser")) {
    function seedAdminUser(PDO $pdo): void
    {
        $users = new UserRepository($pdo);
        $activeSuperadmins = $users->countActiveSuperadmins();

        if ($activeSuperadmins > 0) {
            return;
        }

        $existing = $users->findByEmail("admin@local.com");
        if ($existing !== null) {
            $users->updateRole($existing->id, "superadmin");
            $users->updateIsActive($existing->id, true);
            return;
        }

        $users->create(
            "Super Admin",
            "admin@local.com",
            password_hash("admin123", PASSWORD_DEFAULT),
            "superadmin",
            true
        );
    }
}

if (!function_exists("ensureDatabaseExists")) {
    function ensureDatabaseExists(string $env): void
    {
        $config = getDatabaseConfig();
        $database = $env === "test" ? $config["database_test"] : $config["database"];

        if (!preg_match('/^[A-Za-z0-9_]+$/', $database)) {
            throw new RuntimeException("Nama database tidak valid: " . $database);
        }

        $pdo = new PDO(
            sprintf("mysql:host=%s;port=%s;charset=utf8mb4", $config["host"], $config["port"]),
            $config["username"],
            $config["password"],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        $pdo->exec(
            "CREATE DATABASE IF NOT EXISTS `" . $database . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
        );
    }
}

if (PHP_SAPI === "cli" && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    $env = ($argv[1] ?? "prod") === "test" ? "test" : "prod";

    if (!class_exists(\Programmerkeren\AbsensiOnline\App\Logging::class)) {
        require __DIR__ . "/../vendor/autoload.php";
    }

    ensureDatabaseExists($env);
    $pdo = Database::freshConnection($env);
    migrateSchema($pdo);
    seedMasterData($pdo);
    seedPermissions($pdo);
    seedAdminUser($pdo);
    $backfilled = backfillEmployeesForUsers($pdo);

    echo "Seed selesai (" . $env . "): schema, settings, permissions, admin@local.com / admin123, backfill karyawan: " . $backfilled . PHP_EOL;
}
