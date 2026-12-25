<?php

declare(strict_types=1);

use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Repository\PermissionRepository;
use Programmerkeren\AbsensiOnline\Repository\SettingRepository;
use Programmerkeren\AbsensiOnline\Repository\UserRepository;
use Programmerkeren\AbsensiOnline\Service\PermissionService;
use Programmerkeren\AbsensiOnline\Service\SettingService;

if (!function_exists("ensureColumn")) {
    function ensureColumn(PDO $pdo, string $table, string $column, string $definition): void
    {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?"
        );
        $stmt->execute([$table, $column]);
        if ((int) $stmt->fetchColumn() === 0) {
            $pdo->exec("ALTER TABLE `" . $table . "` ADD COLUMN `" . $column . "` " . $definition);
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

            "CREATE TABLE IF NOT EXISTS employees (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NULL,
                nip VARCHAR(30) NULL,
                name VARCHAR(100) NOT NULL,
                category ENUM('tetap','kontrak','harian') NOT NULL DEFAULT 'harian',
                position VARCHAR(100) NULL,
                phone VARCHAR(30) NULL,
                join_date DATE NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                face_descriptor TEXT NULL,
                face_photo VARCHAR(255) NULL,
                is_dummy TINYINT(1) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_employees_user (user_id),
                UNIQUE KEY uq_employees_nip (nip),
                CONSTRAINT fk_employees_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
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
                clock_in_face_score DECIMAL(5,4) NULL,
                clock_out_face_score DECIMAL(5,4) NULL,
                status ENUM('hadir','terlambat','cuti','izin','sakit','alpha') NOT NULL DEFAULT 'hadir',
                notes VARCHAR(255) NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_attendances_employee_date (employee_id, attendance_date),
                KEY idx_attendances_date (attendance_date),
                CONSTRAINT fk_attendances_employee FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE CASCADE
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
        ensureColumn($pdo, "employees", "face_descriptor", "TEXT NULL AFTER is_active");
        ensureColumn($pdo, "employees", "face_photo", "VARCHAR(255) NULL AFTER face_descriptor");
        ensureColumn($pdo, "employees", "is_dummy", "TINYINT(1) NOT NULL DEFAULT 0 AFTER face_photo");
        ensureColumn($pdo, "attendances", "clock_out_face_score", "DECIMAL(5,4) NULL AFTER clock_in_face_score");
        ensureColumn($pdo, "attendances", "clock_out_photo", "VARCHAR(255) NULL AFTER clock_out_distance_m");
        ensureColumn($pdo, "daily_payslips", "details", "LONGTEXT NULL AFTER take_home_pay");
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

    echo "Seed selesai (" . $env . "): schema, settings, permissions, admin@local.com / admin123" . PHP_EOL;
}
