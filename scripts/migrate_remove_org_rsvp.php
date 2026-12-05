<?php
/**
 * Migration: Remove Organization & RSVP tables/columns, and add atomic check-in constraint.
 * Safe to run multiple times (idempotent).
 */
require_once __DIR__ . '/../config/db.php';

$pdo = get_db();
$driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

if ($driver === 'mysql') {
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");

    // Helper: drop any foreign keys referencing a column or table
    $dropFkOnCol = function (string $table, string $col) use ($pdo) {
        try {
            $rows = $pdo->query("
                SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . $pdo->quote($table) . "
                  AND COLUMN_NAME = " . $pdo->quote($col) . " AND REFERENCED_TABLE_NAME IS NOT NULL
            ")->fetchAll();
            foreach ($rows as $r) {
                $pdo->exec("ALTER TABLE `{$table}` DROP FOREIGN KEY `{$r['CONSTRAINT_NAME']}`");
            }
        } catch (Throwable $t) {}
    };

    $dropColIfExists = function (string $table, string $col) use ($pdo, $dropFkOnCol) {
        try {
            $has = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE " . $pdo->quote($col))->fetch();
            if ($has) {
                $dropFkOnCol($table, $col);
                $pdo->exec("ALTER TABLE `{$table}` DROP COLUMN `{$col}`");
                echo "Dropped {$table}.{$col}\n";
            }
        } catch (Throwable $t) {
            echo "Note dropping {$table}.{$col}: {$t->getMessage()}\n";
        }
    };

    // 1. Drop RSVP tables and columns
    foreach (['invitation_rsvp_answers', 'rsvp_records'] as $tbl) {
        $pdo->exec("DROP TABLE IF EXISTS `{$tbl}`");
        echo "Dropped table {$tbl}\n";
    }
    $dropColIfExists('events', 'rsvp_enabled');
    $dropColIfExists('events', 'rsvp_deadline');

    // 2. Drop Organization columns and table
    foreach (['users', 'events', 'guests', 'invitations', 'audit_logs', 'message_logs', 'notifications', 'security_events'] as $tbl) {
        $dropColIfExists($tbl, 'organization_id');
    }
    $pdo->exec("DROP TABLE IF EXISTS `organizations`");
    echo "Dropped table organizations\n";

    // 3. Enforce unique check-in per invitation to prevent double check-in race conditions
    try {
        // Remove any existing duplicate check-ins keeping the earliest
        $pdo->exec("
            DELETE c1 FROM check_ins c1
            INNER JOIN check_ins c2
            WHERE c1.invitation_id = c2.invitation_id AND c1.id > c2.id
        ");
        $idx = $pdo->query("SHOW INDEX FROM `check_ins` WHERE Key_name = 'check_ins_invitation_unique'")->fetch();
        if (!$idx) {
            $pdo->exec("ALTER TABLE `check_ins` ADD UNIQUE KEY `check_ins_invitation_unique` (`invitation_id`)");
            echo "Added unique index check_ins_invitation_unique\n";
        }
    } catch (Throwable $t) {
        echo "Note check_ins unique index: {$t->getMessage()}\n";
    }

    $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
    echo "MIGRATION COMPLETE (MySQL).\n";
} else {
    foreach (['invitation_rsvp_answers', 'rsvp_records', 'organizations'] as $tbl) {
        $pdo->exec("DROP TABLE IF EXISTS {$tbl}");
    }
    try {
        $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS check_ins_invitation_unique ON check_ins(invitation_id)");
    } catch (Throwable $t) {}
    echo "MIGRATION COMPLETE (SQLite).\n";
}
