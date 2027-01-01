<?php

declare(strict_types=1);

/**
 * Cron Notifier 24 Jam — GROWBLOX World Farming Tracker
 * Jalankan tiap 1 menit via crontab di VPS:
 *   * * * * * /usr/bin/php /var/www/roblox-tracker/cron/notify_discord.php >> /var/log/growblox-cron.log 2>&1
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once dirname(__DIR__) . '/config/db.php';

$pdo    = db();
$appUrl = rtrim(env_val('APP_URL', 'https://roblox.ergigibrani.my.id'), '/');

$stmt = $pdo->query(
    "SELECT w.id, w.world_name, w.farmable, w.tree_count, w.notes, w.harvest_at,
            u.username, u.discord_webhook
     FROM farm_worlds w
     INNER JOIN users u ON u.id = w.user_id
     WHERE w.status = 'growing'
       AND w.harvest_at IS NOT NULL
       AND w.harvest_at <= NOW()
       AND w.discord_notified_at IS NULL
       AND u.discord_webhook IS NOT NULL
       AND u.discord_webhook <> ''
     ORDER BY w.harvest_at ASC
     LIMIT 30"
);

$rows = $stmt->fetchAll();
if (empty($rows)) {
    exit(0);
}

$markStmt = $pdo->prepare('UPDATE farm_worlds SET discord_notified_at = NOW() WHERE id = ?');

foreach ($rows as $r) {
    $embed = [
        'title'       => "READY PANEN! — World {$r['world_name']}",
        'description' => "Hai **@{$r['username']}**, world farming kamu sudah matang dan siap dipanen sekarang!",
        'color'       => 2278750, // Emerald green
        'fields'      => [
            ['name' => 'World',        'value' => $r['world_name'], 'inline' => true],
            ['name' => 'Bibit',        'value' => $r['farmable'],   'inline' => true],
            ['name' => 'Jumlah Pohon', 'value' => number_format((int) $r['tree_count'], 0, ',', '.') . ' pohon', 'inline' => true],
            ['name' => 'Dashboard',    'value' => $appUrl,          'inline' => false],
        ],
        'footer'      => ['text' => 'GROWBLOX Farm Tracker • Auto Notif 24 Jam'],
        'timestamp'   => gmdate('c'),
    ];

    if (! empty($r['notes'])) {
        $embed['fields'][] = ['name' => 'Catatan', 'value' => (string) $r['notes'], 'inline' => false];
    }

    $res = send_discord_webhook((string) $r['discord_webhook'], $embed);
    if ($res['ok']) {
        $markStmt->execute([(int) $r['id']]);
        echo '[' . date('Y-m-d H:i:s') . "] SENT -> {$r['username']} / {$r['world_name']}\n";
    } else {
        echo '[' . date('Y-m-d H:i:s') . "] FAIL -> {$r['username']} / {$r['world_name']}: {$res['error']}\n";
    }
}
