<?php
declare(strict_types=1);

use nexpell\LoginSecurity;

if (!function_exists('joinusLegacyDemoTeamNames')) {
    function joinusLegacyDemoTeamNames(): array
    {
        return [
            'Alpha Squad (CS2)',
            'Bravo Squad (Valorant)',
            'Community Squad',
        ];
    }
}

if (!function_exists('joinusIsLegacyDemoTeamName')) {
    function joinusIsLegacyDemoTeamName(string $teamName): bool
    {
        return in_array(trim($teamName), joinusLegacyDemoTeamNames(), true);
    }
}

if (!function_exists('joinusEnsureUserlistBridge')) {
    function joinusEnsureUserlistBridge(mysqli $db): void
    {
        $column = safe_query("SHOW COLUMNS FROM plugins_joinus_applications LIKE 'created_userID'");
        if (!$column || mysqli_num_rows($column) === 0) {
            safe_query("ALTER TABLE plugins_joinus_applications ADD COLUMN created_userID INT(11) DEFAULT NULL AFTER mail_sent_at");
        }

        $squadNameColumn = safe_query("SHOW COLUMNS FROM plugins_joinus_applications LIKE 'squad_name'");
        if (!$squadNameColumn || mysqli_num_rows($squadNameColumn) === 0) {
            safe_query("ALTER TABLE plugins_joinus_applications ADD COLUMN squad_name VARCHAR(160) NOT NULL DEFAULT '' AFTER squad_id");
        }

        safe_query("
            CREATE TABLE IF NOT EXISTS plugins_joinus_userlist_teams (
                profile_mode ENUM('club','business','gaming','general') NOT NULL DEFAULT 'club',
                team_name VARCHAR(160) NOT NULL,
                is_enabled TINYINT(1) NOT NULL DEFAULT 1,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (profile_mode, team_name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $legacyNames = array_map(static fn(string $name): string => "'" . escape($name) . "'", joinusLegacyDemoTeamNames());
        if (!empty($legacyNames)) {
            $legacySql = implode(',', $legacyNames);
            safe_query("DELETE FROM plugins_joinus_squads WHERE name IN ({$legacySql})");
            safe_query("DELETE FROM plugins_joinus_userlist_teams WHERE team_name IN ({$legacySql})");
            safe_query("UPDATE plugins_joinus_applications SET squad_name = '' WHERE squad_name IN ({$legacySql})");
        }

        $userlistFunctions = dirname(__DIR__, 2) . '/userlist/userlist-functions.php';
        if (is_file($userlistFunctions)) {
            require_once $userlistFunctions;
            if (function_exists('userlist_ensure_schema')) {
                userlist_ensure_schema($db);
            }
        }
    }
}

if (!function_exists('joinusCurrentUserlistProfileMode')) {
    function joinusCurrentUserlistProfileMode(mysqli $db): string
    {
        joinusEnsureUserlistBridge($db);
        if (function_exists('userlist_load_settings') && function_exists('userlist_profile_mode')) {
            return userlist_profile_mode(userlist_load_settings($db));
        }
        return 'club';
    }
}

if (!function_exists('joinusLoadUserlistTeams')) {
    function joinusLoadUserlistTeams(mysqli $db, bool $onlyEnabled = false): array
    {
        joinusEnsureUserlistBridge($db);

        $profileMode = joinusCurrentUserlistProfileMode($db);
        $teams = [];

        if (function_exists('userlist_load_profile_options')) {
            $options = userlist_load_profile_options($db, $profileMode);
            foreach (($options['squad'] ?? []) as $teamName) {
                $teamName = trim((string)$teamName);
                if ($teamName !== '' && !joinusIsLegacyDemoTeamName($teamName)) {
                    $teams[$teamName] = $teamName;
                }
            }
        }

        $res = safe_query("SELECT DISTINCT squad_name FROM plugins_userlist_profiles WHERE squad_name <> '' ORDER BY squad_name ASC");
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $teamName = trim((string)($row['squad_name'] ?? ''));
            if ($teamName !== '' && !joinusIsLegacyDemoTeamName($teamName)) {
                $teams[$teamName] = $teamName;
            }
        }

        $enabled = [];
        $hasStoredState = false;
        $modeSql = escape($profileMode);
        $resEnabled = safe_query("SELECT team_name, is_enabled FROM plugins_joinus_userlist_teams WHERE profile_mode = '{$modeSql}'");
        while ($resEnabled && ($row = mysqli_fetch_assoc($resEnabled))) {
            $teamName = trim((string)($row['team_name'] ?? ''));
            if ($teamName !== '' && !joinusIsLegacyDemoTeamName($teamName)) {
                $enabled[$teamName] = (int)($row['is_enabled'] ?? 0) === 1;
                $hasStoredState = true;
            }
        }

        natcasesort($teams);
        $result = [];
        foreach ($teams as $teamName) {
            $isEnabled = !$hasStoredState || !array_key_exists($teamName, $enabled) || !empty($enabled[$teamName]);
            if ($onlyEnabled && !$isEnabled) {
                continue;
            }
            $result[] = [
                'name' => $teamName,
                'value' => $teamName,
                'is_enabled' => $isEnabled ? 1 : 0,
            ];
        }

        return $result;
    }
}

if (!function_exists('joinusSaveEnabledUserlistTeams')) {
    function joinusSaveEnabledUserlistTeams(mysqli $db, array $selectedTeams): void
    {
        joinusEnsureUserlistBridge($db);
        $profileMode = joinusCurrentUserlistProfileMode($db);
        $selected = [];
        foreach ($selectedTeams as $teamName) {
            $teamName = trim((string)$teamName);
            if ($teamName !== '') {
                $selected[$teamName] = true;
            }
        }

        $teams = joinusLoadUserlistTeams($db, false);
        $stmt = $db->prepare("
            INSERT INTO plugins_joinus_userlist_teams (profile_mode, team_name, is_enabled)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE is_enabled = VALUES(is_enabled), updated_at = CURRENT_TIMESTAMP
        ");
        if (!$stmt) {
            return;
        }

        foreach ($teams as $team) {
            $teamName = (string)$team['name'];
            $isEnabled = !empty($selected[$teamName]) ? 1 : 0;
            $stmt->bind_param('ssi', $profileMode, $teamName, $isEnabled);
            $stmt->execute();
        }
        $stmt->close();
    }
}

if (!function_exists('joinusSquadNameById')) {
    function joinusSquadNameById(mysqli $db, int $squadId): string
    {
        if ($squadId <= 0) {
            return '';
        }
        $stmt = $db->prepare("SELECT name FROM plugins_joinus_squads WHERE id = ? LIMIT 1");
        if (!$stmt) {
            return '';
        }
        $stmt->bind_param('i', $squadId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return trim((string)($row['name'] ?? ''));
    }
}

if (!function_exists('joinusRoleNameById')) {
    function joinusRoleNameById(mysqli $db, int $roleId): string
    {
        if ($roleId <= 0) {
            return '';
        }
        $stmt = $db->prepare("SELECT role_name FROM user_roles WHERE roleID = ? LIMIT 1");
        if (!$stmt) {
            return '';
        }
        $stmt->bind_param('i', $roleId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return trim((string)($row['role_name'] ?? ''));
    }
}

if (!function_exists('joinusAssignUserlistTeam')) {
    function joinusAssignUserlistTeam(mysqli $db, int $userId, string $teamName, string $position = '', string $status = 'active'): bool
    {
        joinusEnsureUserlistBridge($db);
        $teamName = trim($teamName);
        $position = trim($position);
        $allowedStatus = function_exists('userlist_status_labels') ? array_keys(userlist_status_labels()) : ['active','inactive','trial','staff'];
        if (!in_array($status, $allowedStatus, true)) {
            $status = 'active';
        }
        if ($userId <= 0 || $teamName === '' || joinusIsLegacyDemoTeamName($teamName)) {
            return false;
        }

        $stmt = $db->prepare("
            INSERT INTO plugins_userlist_profiles (userID, squad_name, member_position, member_tag, member_status)
            VALUES (?, ?, ?, '', ?)
            ON DUPLICATE KEY UPDATE
                squad_name = VALUES(squad_name),
                member_position = CASE
                    WHEN VALUES(member_position) <> '' THEN VALUES(member_position)
                    ELSE member_position
                END,
                member_status = VALUES(member_status)
        ");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('isss', $userId, $teamName, $position, $status);
        $ok = $stmt->execute();
        $stmt->close();

        if ($ok && function_exists('userlist_load_settings') && function_exists('userlist_profile_mode')) {
            $settings = userlist_load_settings($db);
            $profileMode = userlist_profile_mode($settings);
            $stmtOption = $db->prepare("
                INSERT INTO plugins_userlist_profile_options (profile_mode, option_type, label, sort_order)
                VALUES (?, 'squad', ?, 100)
                ON DUPLICATE KEY UPDATE updated_at = CURRENT_TIMESTAMP
            ");
            if ($stmtOption) {
                $stmtOption->bind_param('ss', $profileMode, $teamName);
                $stmtOption->execute();
                $stmtOption->close();
            }
        }

        return $ok;
    }
}

function joinusBuildUsername(string $name, string $email): string
{
    $base = trim($name);
    if ($base === '') {
        $base = strstr($email, '@', true) ?: 'user';
    }

    $base = strtolower($base);
    $base = preg_replace('/[^a-z0-9]+/', '_', $base);
    $base = trim((string)$base, '_');
    $base = substr($base !== '' ? $base : 'user', 0, 24);

    return $base !== '' ? $base : 'user';
}

function joinusUsernameExists(mysqli $db, string $username): bool
{
    $stmt = $db->prepare("SELECT userID FROM users WHERE username = ? LIMIT 1");
    if (!$stmt) {
        return true;
    }

    $stmt->bind_param('s', $username);
    $stmt->execute();
    $stmt->store_result();
    $exists = $stmt->num_rows > 0;
    $stmt->close();

    return $exists;
}

function joinusResolveUniqueUsername(mysqli $db, string $name, string $email): string
{
    $base = joinusBuildUsername($name, $email);
    $candidate = $base;
    $suffix = 1;

    while (joinusUsernameExists($db, $candidate)) {
        $candidate = substr($base, 0, max(1, 24 - strlen((string)$suffix) - 1)) . '_' . $suffix;
        $suffix++;
    }

    return $candidate;
}

function createUserFromJoinUs(int $applicationId): array
{
    global $_database, $languageService;

    joinusEnsureUserlistBridge($_database);

    $stmt = $_database->prepare("
        SELECT id, email, name, role, role_custom, squad_id, squad_name, type, status, admin_note
        FROM plugins_joinus_applications
        WHERE id = ?
        LIMIT 1
    ");
    if (!$stmt) {
        return ['success' => false, 'error' => true, 'message' => 'JoinUs application could not be loaded.'];
    }

    $stmt->bind_param("i", $applicationId);
    $stmt->execute();
    $application = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$application) {
        return ['success' => false, 'error' => true, 'message' => $languageService->get('todo_not_found')];
    }

    $email = trim((string)($application['email'] ?? ''));
    $name = trim((string)($application['name'] ?? ''));
    $requestedRoleId = (int)($application['role'] ?? 0);
    $requestedSquadId = (int)($application['squad_id'] ?? 0);
    $requestedSquadName = trim((string)($application['squad_name'] ?? ''));

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'error' => true, 'message' => $languageService->get('create_user_invalid_email') ?: 'JoinUs application has no valid email address.'];
    }

    $stmt = $_database->prepare("SELECT userID, username FROM users WHERE email = ? LIMIT 1");
    if (!$stmt) {
        return ['success' => false, 'error' => true, 'message' => 'User lookup failed.'];
    }
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $existingUser = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($existingUser) {
        return [
            'success' => false,
            'error' => true,
            'message' => str_replace(
                ['%email%', '%username%'],
                [$email, (string)($existingUser['username'] ?? '')],
                $languageService->get('create_user_exists') ?: 'A user with this email already exists.'
            )
        ];
    }

    $username = joinusResolveUniqueUsername($_database, $name, $email);
    $plainPassword = LoginSecurity::generatePepper();
    $pepperPlain = LoginSecurity::generatePepper();
    $pepperEncrypted = LoginSecurity::encryptPepper($pepperPlain);
    $passwordHash = LoginSecurity::createPasswordHash($plainPassword, $email, $pepperPlain);

    $roleId = $requestedRoleId > 0 ? $requestedRoleId : 1;
    $isActive = 1;

    $stmt = $_database->prepare("
        INSERT INTO users (username, email, registerdate, role, is_active, password_hash, password_pepper)
        VALUES (?, ?, CURRENT_TIMESTAMP(), ?, ?, ?, ?)
    ");
    if (!$stmt) {
        return ['success' => false, 'error' => true, 'message' => 'User creation prepare failed.'];
    }

    $stmt->bind_param('ssiiss', $username, $email, $roleId, $isActive, $passwordHash, $pepperEncrypted);
    if (!$stmt->execute()) {
        $stmt->close();
        return ['success' => false, 'error' => true, 'message' => 'User creation failed.'];
    }

    $userId = (int)$_database->insert_id;
    $stmt->close();

    $stmt = $_database->prepare("INSERT INTO user_username (userID, username) VALUES (?, ?)");
    if ($stmt) {
        $stmt->bind_param('is', $userId, $username);
        $stmt->execute();
        $stmt->close();
    }

    $assignedAt = date('Y-m-d H:i:s');
    $stmt = $_database->prepare("
        INSERT INTO user_role_assignments (userID, roleID, assigned_at)
        VALUES (?, ?, ?)
    ");
    if ($stmt) {
        $stmt->bind_param('iis', $userId, $roleId, $assignedAt);
        $stmt->execute();
        $stmt->close();
    }

    $notePrefix = 'Created user #' . $userId . ' (' . $username . ') on ' . $assignedAt . '.';
    $adminNote = trim((string)($application['admin_note'] ?? ''));
    $newNote = $adminNote !== '' ? $notePrefix . "\n" . $adminNote : $notePrefix;

    $stmt = $_database->prepare("
        UPDATE plugins_joinus_applications
        SET status = 'accepted',
            last_status = status,
            processed_at = NOW(),
            admin_note = ?,
            created_userID = ?
        WHERE id = ?
    ");
    if ($stmt) {
        $stmt->bind_param('sii', $newNote, $userId, $applicationId);
        $stmt->execute();
        $stmt->close();
    }

    $squadName = $requestedSquadName !== '' ? $requestedSquadName : joinusSquadNameById($_database, $requestedSquadId);
    $position = trim((string)($application['role_custom'] ?? ''));
    if ($position === '') {
        $position = joinusRoleNameById($_database, $roleId);
    }
    if ($squadName !== '' && !joinusIsLegacyDemoTeamName($squadName)) {
        joinusAssignUserlistTeam($_database, $userId, $squadName, $position, 'active');
    }

    return [
        'success' => true,
        'message' => str_replace(
            ['%username%', '%email%', '%password%', '%user_id%'],
            [$username, $email, $plainPassword, (string)$userId],
            $languageService->get('create_user_success') ?: 'User created successfully.'
        ),
        'user_id' => $userId,
        'username' => $username,
        'password' => $plainPassword
    ];
}
