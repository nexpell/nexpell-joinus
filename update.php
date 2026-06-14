<?php
declare(strict_types=1);

if (!function_exists('safe_query')) {
    die('Access denied');
}

global $str, $modulname, $version, $plugin;

$modulname = 'joinus';
$version = isset($plugin['version']) ? (string)$plugin['version'] : ($version ?? '0.0.0');
$str = 'JoinUs';

require __DIR__ . '/install.php';

if (!function_exists('joinus_table_has_column')) {
    function joinus_table_has_column(string $table, string $column): bool
    {
        global $_database;
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table) ?? '';
        $column = preg_replace('/[^a-zA-Z0-9_]/', '', $column) ?? '';
        if ($table === '' || $column === '') {
            return false;
        }
        $result = $_database->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
        return $result instanceof mysqli_result && $result->num_rows > 0;
    }
}

if (!joinus_table_has_column('plugins_joinus_applications', 'created_userID')) {
    safe_query("ALTER TABLE plugins_joinus_applications ADD COLUMN created_userID INT(11) DEFAULT NULL AFTER mail_sent_at");
}

if (!joinus_table_has_column('plugins_joinus_applications', 'squad_name')) {
    safe_query("ALTER TABLE plugins_joinus_applications ADD COLUMN squad_name VARCHAR(160) NOT NULL DEFAULT '' AFTER squad_id");
}
