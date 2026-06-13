<?php
declare(strict_types=1);

global $_database;

if (!function_exists('safe_query')) {
    die('Access denied');
}

global $plugin;

$modulname = 'joinus';
$version = isset($plugin['version']) ? (string)$plugin['version'] : ($version ?? '1.0.3.3');
$pluginName = 'JoinUs';
$pluginPath = 'includes/plugins/joinus/';

if (!function_exists('joinus_sql')) {
    function joinus_sql($value): string
    {
        return escape((string)$value);
    }
}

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

/* =========================================================
   JOINUS PLUGIN - INSTALLER
========================================================= */

/* =========================================================
   plugins_joinus_applications
========================================================= */
safe_query("
CREATE TABLE IF NOT EXISTS plugins_joinus_applications (
  id INT(11) NOT NULL AUTO_INCREMENT,
  name VARCHAR(255) DEFAULT NULL,
  email VARCHAR(255) DEFAULT NULL,
  message TEXT DEFAULT NULL,
  role INT(11) NOT NULL DEFAULT 0,
  role_custom VARCHAR(255) DEFAULT NULL,
  squad_id INT(11) DEFAULT NULL,
  squad_name VARCHAR(160) NOT NULL DEFAULT '',
  type VARCHAR(50) DEFAULT 'team',
  status ENUM('new','review','accepted','rejected') DEFAULT 'new',
  admin_note TEXT DEFAULT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  last_status VARCHAR(20) DEFAULT 'new',
  processed_at DATETIME DEFAULT NULL,
  mail_sent_at DATETIME DEFAULT NULL,
  created_userID INT(11) DEFAULT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
");

if (!joinus_table_has_column('plugins_joinus_applications', 'created_userID')) {
    safe_query("ALTER TABLE plugins_joinus_applications ADD COLUMN created_userID INT(11) DEFAULT NULL AFTER mail_sent_at");
}

if (!joinus_table_has_column('plugins_joinus_applications', 'squad_name')) {
    safe_query("ALTER TABLE plugins_joinus_applications ADD COLUMN squad_name VARCHAR(160) NOT NULL DEFAULT '' AFTER squad_id");
}

/* =========================================================
   plugins_joinus_roles
========================================================= */
safe_query("
CREATE TABLE IF NOT EXISTS plugins_joinus_roles (
  id INT(11) NOT NULL AUTO_INCREMENT,
  role_id INT(11) NOT NULL,
  is_enabled TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_joinus_role (role_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
");

/* =========================================================
   plugins_joinus_squads
========================================================= */
safe_query("
CREATE TABLE IF NOT EXISTS plugins_joinus_squads (
  id INT(11) NOT NULL AUTO_INCREMENT,
  name VARCHAR(255) NOT NULL,
  is_enabled TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
");

safe_query("
CREATE TABLE IF NOT EXISTS plugins_joinus_userlist_teams (
  profile_mode ENUM('club','business','gaming','general') NOT NULL DEFAULT 'club',
  team_name VARCHAR(160) NOT NULL,
  is_enabled TINYINT(1) NOT NULL DEFAULT 1,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (profile_mode, team_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

/* =========================================================
   plugins_joinus_types
========================================================= */
safe_query("
CREATE TABLE IF NOT EXISTS plugins_joinus_types (
  id INT(11) NOT NULL AUTO_INCREMENT,
  type_key VARCHAR(32) NOT NULL,
  label VARCHAR(255) NOT NULL,
  is_enabled TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_joinus_type (type_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
");

/* =========================================================
   DEFAULT TYPES
========================================================= */
safe_query("
INSERT IGNORE INTO plugins_joinus_types (type_key, label, is_enabled, sort_order) VALUES
('team',    'Team',    1, 1),
('partner', 'Partner', 1, 2),
('squad',   'Squad',   1, 3)
");

/* =========================================================
   DEFAULT JOINUS ROLES
========================================================= */
$res = safe_query("
    SELECT roleID
    FROM user_roles
    WHERE is_active = 1 AND roleID != 1
");

while ($res && ($row = mysqli_fetch_assoc($res))) {
    safe_query("
        INSERT IGNORE INTO plugins_joinus_roles (role_id, is_enabled)
        VALUES (" . (int) $row['roleID'] . ", 1)
    ");
}

/* =========================================================
   PLUGIN REGISTRIEREN
========================================================= */
$pluginColumns = [
    'pluginID' => "''",
    'modulname' => "'joinus'",
    'admin_file' => "'admin_joinus'",
    'activate' => '1',
    'author' => "'T-Seven'",
    'website' => "'https://www.nexpell.de'",
    'index_link' => "'joinus'",
    'hiddenfiles' => "''",
    'version' => "'" . joinus_sql($version) . "'",
    'path' => "'" . joinus_sql($pluginPath) . "'",
    'status_display' => '1',
    'plugin_display' => '1',
    'widget_display' => '1',
    'delete_display' => '1',
    'sidebar' => "'deactivated'",
];
if (joinus_table_has_column('settings_plugins', 'name')) {
    $pluginColumns = ['pluginID' => "''", 'name' => "'JoinUs'"] + array_slice($pluginColumns, 1, null, true);
}
if (joinus_table_has_column('settings_plugins', 'info')) {
    $pluginColumns = array_slice($pluginColumns, 0, 3, true) + ['info' => "'JoinUs Bewerbungsformular'"] + array_slice($pluginColumns, 3, null, true);
}
foreach (array_keys($pluginColumns) as $column) {
    if (!joinus_table_has_column('settings_plugins', $column)) {
        unset($pluginColumns[$column]);
    }
}
$pluginUpdates = [];
foreach (array_keys($pluginColumns) as $column) {
    if ($column === 'pluginID' || $column === 'modulname') {
        continue;
    }
    $pluginUpdates[] = "`{$column}` = VALUES(`{$column}`)";
}
safe_query("
    INSERT INTO settings_plugins
        (`" . implode('`, `', array_keys($pluginColumns)) . "`)
    VALUES
        (" . implode(', ', array_values($pluginColumns)) . ")
    ON DUPLICATE KEY UPDATE
        " . implode(",\n        ", $pluginUpdates) . "
");

safe_query("
    INSERT INTO settings_plugins_lang
        (content_key, language, content, modulname, updated_at)
    VALUES
        ('plugin_name_joinus', 'de', 'JoinUs', 'joinus', NOW()),
        ('plugin_name_joinus', 'en', 'JoinUs', 'joinus', NOW()),
        ('plugin_name_joinus', 'it', 'JoinUs', 'joinus', NOW()),
        ('plugin_info_joinus', 'de', 'JoinUs Bewerbungsformular', 'joinus', NOW()),
        ('plugin_info_joinus', 'en', 'JoinUs application form', 'joinus', NOW()),
        ('plugin_info_joinus', 'it', 'Modulo di candidatura JoinUs', 'joinus', NOW())
    ON DUPLICATE KEY UPDATE
        content = VALUES(content),
        modulname = VALUES(modulname),
        updated_at = VALUES(updated_at)
");

$installedRes = safe_query("SELECT id FROM settings_plugins_installed WHERE modulname = 'joinus' ORDER BY id ASC LIMIT 1");
if ($installedRes && mysqli_fetch_assoc($installedRes)) {
    safe_query("
        UPDATE settings_plugins_installed
        SET name = 'JoinUs',
            description = 'JoinUs application form',
            version = '" . joinus_sql($version) . "',
            author = 'T-Seven',
            url = 'https://www.nexpell.de',
            folder = 'joinus',
            installed_date = NOW()
        WHERE modulname = 'joinus'
    ");
} else {
    safe_query("
        INSERT INTO settings_plugins_installed
            (name, modulname, description, version, author, url, folder, installed_date)
        VALUES
            ('JoinUs', 'joinus', 'JoinUs application form', '" . joinus_sql($version) . "', 'T-Seven', 'https://www.nexpell.de', 'joinus', NOW())
    ");
}

$subColumns = [
    'mnavID' => '3',
    'modulname' => "'joinus'",
    'url' => "'index.php?site=joinus'",
    'sort' => '3',
    'indropdown' => '1',
    'last_modified' => 'NOW()',
];
if (joinus_table_has_column('navigation_website_sub', 'name')) {
    $subColumns = ['mnavID' => '3', 'name' => "'Join Us'"] + array_slice($subColumns, 1, null, true);
}
$subUpdates = [];
foreach (array_keys($subColumns) as $column) {
    if ($column === 'modulname') {
        continue;
    }
    $subUpdates[] = "`{$column}` = VALUES(`{$column}`)";
}
safe_query("
    INSERT INTO navigation_website_sub
        (`" . implode('`, `', array_keys($subColumns)) . "`)
    VALUES
        (" . implode(', ', array_values($subColumns)) . ")
    ON DUPLICATE KEY UPDATE
        " . implode(",\n        ", $subUpdates) . "
");
$snavID = 0;
$snavRes = safe_query("
    SELECT snavID FROM navigation_website_sub
    WHERE modulname = 'joinus' OR url = 'index.php?site=joinus'
    ORDER BY snavID ASC LIMIT 1
");
if ($snavRes && ($snavRow = mysqli_fetch_assoc($snavRes))) {
    $snavID = (int) ($snavRow['snavID'] ?? 0);
}

if ($snavID > 0) {
    safe_query("
        INSERT INTO navigation_website_lang
            (content_key, language, content, modulname, updated_at)
        VALUES
            ('nav_sub_{$snavID}', 'de', 'Join Us', 'joinus', NOW()),
            ('nav_sub_{$snavID}', 'en', 'Join Us', 'joinus', NOW()),
            ('nav_sub_{$snavID}', 'it', 'Unisciti', 'joinus', NOW())
        ON DUPLICATE KEY UPDATE
            content = VALUES(content),
            modulname = VALUES(modulname),
            updated_at = VALUES(updated_at)
    ");
}

/* =========================================================
   ADMIN NAVIGATION
========================================================= */
$linkID = 0;
$linkRes = safe_query("
    SELECT linkID FROM navigation_dashboard_links
    WHERE modulname = 'joinus'
    ORDER BY linkID ASC LIMIT 1
");
if ($linkRes && ($linkRow = mysqli_fetch_assoc($linkRes))) {
    $linkID = (int) ($linkRow['linkID'] ?? 0);
    $linkColumns = [
        'catID' => '5',
        'url' => "'admincenter.php?site=admin_joinus'",
        'sort' => '1',
    ];
    if (joinus_table_has_column('navigation_dashboard_links', 'name')) {
        $linkColumns = ['catID' => '5', 'name' => "'JoinUs'"] + array_slice($linkColumns, 1, null, true);
    }
    $linkUpdates = [];
    foreach ($linkColumns as $column => $value) {
        if (joinus_table_has_column('navigation_dashboard_links', $column)) {
            $linkUpdates[] = "`{$column}` = {$value}";
        }
    }
    if ($linkUpdates) {
        safe_query("
            UPDATE navigation_dashboard_links SET
                " . implode(",\n                ", $linkUpdates) . "
            WHERE linkID = " . $linkID . "
        ");
    }
} else {
    $linkColumns = [
        'catID' => '5',
        'modulname' => "'joinus'",
        'url' => "'admincenter.php?site=admin_joinus'",
        'sort' => '1',
    ];
    if (joinus_table_has_column('navigation_dashboard_links', 'name')) {
        $linkColumns = ['catID' => '5', 'name' => "'JoinUs'"] + array_slice($linkColumns, 1, null, true);
    }
    safe_query("
        INSERT INTO navigation_dashboard_links
            (`" . implode('`, `', array_keys($linkColumns)) . "`)
        VALUES
            (" . implode(', ', array_values($linkColumns)) . ")
    ");
    $linkID = (int) mysqli_insert_id($_database);
}

if ($linkID > 0) {
    safe_query("
        INSERT INTO navigation_dashboard_lang
            (content_key, language, content, modulname, updated_at)
        VALUES
            ('nav_link_{$linkID}', 'de', 'JoinUs', 'joinus', NOW()),
            ('nav_link_{$linkID}', 'en', 'JoinUs', 'joinus', NOW()),
            ('nav_link_{$linkID}', 'it', 'JoinUs', 'joinus', NOW())
        ON DUPLICATE KEY UPDATE
            content = VALUES(content),
            modulname = VALUES(modulname),
            updated_at = VALUES(updated_at)
    ");
}

/* =========================================================
   ADMIN RECHTE (SUPERADMIN)
========================================================= */
safe_query("
INSERT IGNORE INTO user_role_admin_navi_rights
(id, roleID, type, modulname)
VALUES
('', 1, 'link', 'joinus')
");

return true;
