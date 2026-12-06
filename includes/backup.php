<?php
/**
 * Create a full SQL dump (PDO only, no mysqldump needed) and log it in backup_logs.
 * $suffix is appended to the filename (used for the weekly Saturday identifier).
 */
function create_backup(string $type = 'manual', ?int $createdBy = null, string $suffix = ''): array {
    $pdo = db();

    if (!is_dir(BACKUP_DIR) && !@mkdir(BACKUP_DIR, 0755, true)) {
        return ['ok' => false, 'message' => 'Backup directory missing.'];
    }

    $filename = 'market_stall_backup_' . date('Y-m-d_His') . $suffix . '.sql';
    $path = BACKUP_DIR . $filename;

    $fh = @fopen($path, 'w');
    if (!$fh) return ['ok' => false, 'message' => 'Cannot create backup file.'];

    fwrite($fh, "-- Public Market Stall Management System backup\n");
    fwrite($fh, "-- Generated: " . date('c') . "\n");
    fwrite($fh, "SET FOREIGN_KEY_CHECKS=0;\n\n");

    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $table) {
        $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM);
        fwrite($fh, "DROP TABLE IF EXISTS `$table`;\n");
        fwrite($fh, $create[1] . ";\n\n");

        $rows = $pdo->query("SELECT * FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
        if ($rows) {
            $cols = array_keys($rows[0]);
            $colList = '`' . implode('`,`', $cols) . '`';
            foreach ($rows as $row) {
                $vals = [];
                foreach ($cols as $c) {
                    $vals[] = $row[$c] === null ? 'NULL' : $pdo->quote((string)$row[$c]);
                }
                fwrite($fh, "INSERT INTO `$table` ($colList) VALUES (" . implode(',', $vals) . ");\n");
            }
            fwrite($fh, "\n");
        }
    }
    fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
    fclose($fh);

    $size = (int)filesize($path);
    $pdo->prepare(
        'INSERT INTO backup_logs (backup_filename, backup_type, file_size, created_by, status)
         VALUES (?, ?, ?, ?, ?)'
    )->execute([$filename, $type, $size, $createdBy, 'success']);

    return ['ok' => true, 'filename' => $filename, 'size' => $size];
}

/**
 * Automatic weekly backup: runs on Saturdays, once per ISO week.
 * Never throws, so a backup problem can never break a page.
 */
function maybe_run_saturday_backup(): void {
    if (!is_saturday()) return;
    if ((string)app_setting('backup_auto_enabled', '1') === '0') return;   // switched off in Settings

    $week = week_identifier();
    // Try at most once per session per week (avoids retry storms if a backup fails)
    if (($_SESSION['saturday_backup_checked'] ?? '') === $week) return;
    $_SESSION['saturday_backup_checked'] = $week;

    try {
        $stmt = db()->prepare(
            "SELECT id FROM backup_logs WHERE backup_type = 'saturday' AND backup_filename LIKE ? LIMIT 1"
        );
        $stmt->execute(['%' . $week . '%']);
        if ($stmt->fetch()) return;

        $res = create_backup('saturday', null, '_' . $week);
        if (!empty($res['ok'])) {
            audit_log('backup_saturday', 'backups', null, 'Auto Saturday backup ' . $res['filename']);
        }
    } catch (Throwable $e) {
        error_log('Saturday backup failed: ' . $e->getMessage());
    }
}
