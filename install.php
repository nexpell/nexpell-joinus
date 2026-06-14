<?php
declare(strict_types=1);

if (!function_exists('safe_query')) {
    die('Access denied');
}

global $plugin;

PluginInstallerHelper::install([

    'modulname'  => 'joinus',
    'name'       => 'JoinUs',
    'version'    => (string)($plugin['version'] ?? '0.0.0'),
    'author'     => 'T-Seven',
    'website'    => 'https://www.nexpell.de',
    'path'       => 'includes/plugins/joinus/',

    'admin_file' => 'admin_joinus',
    'index_link' => 'joinus',
    'sidebar'    => 'deactivated',

    'languages' => [
        'plugin_info_joinus' => [
            'de' => 'JoinUs Bewerbungsformular',
            'en' => 'JoinUs application form',
            'it' => 'Modulo di candidatura JoinUs'
        ]
    ],

    'permissions' => [
        'joinus'
    ],

    'admin_navigation' => [
        [
            'url'   => 'admincenter.php?site=admin_joinus',
            'catID' => 5,
            'sort'  => 1,
            'labels' => [
                'de' => 'JoinUs',
                'en' => 'JoinUs',
                'it' => 'JoinUs'
            ]
        ]
    ],

    'website_navigation' => [
        [
            'url'        => 'index.php?site=joinus',
            'mnavID'     => 3,
            'sort'       => 3,
            'indropdown' => 1,
            'labels' => [
                'de' => 'Join Us',
                'en' => 'Join Us',
                'it' => 'Unisciti'
            ]
        ]
    ]

]);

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
    WHERE is_active = 1
      AND roleID != 1
");

while ($res && ($row = mysqli_fetch_assoc($res))) {

    safe_query("
        INSERT INTO plugins_joinus_roles
            (role_id, is_enabled)
        VALUES
            (" . (int)$row['roleID'] . ", 1)
        ON DUPLICATE KEY UPDATE
            is_enabled = VALUES(is_enabled)
    ");
}
