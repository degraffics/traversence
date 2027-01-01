<?php
// #555's page bench: a seeded MariaDB (lv_main), accounts and their sessions. php setup.php <app dir>
declare(strict_types=1);
$app = $argv[1];
$pdo = new PDO('mysql:host=127.0.0.1;dbname=lv_main;charset=utf8mb4', 'tv', 'tv', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE lv_main'); $pdo->exec('CREATE DATABASE lv_main'); $pdo->exec('USE lv_main');
$pdo->exec((string) file_get_contents('/home/user/traversence/tools/release-b-tests/schema.sql'));
$q = fn (string $s) => $pdo->exec($s);
$q("CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190), display_name VARCHAR(100), home_cluster_id INT NULL, role VARCHAR(20) DEFAULT 'member', is_admin TINYINT DEFAULT 0, session_version INT DEFAULT 0, email_verified_at DATETIME NULL, created_at DATETIME NULL, username VARCHAR(60) NULL, avatar_url VARCHAR(300) NULL)");
$q("CREATE TABLE staff_accounts (id INT AUTO_INCREMENT PRIMARY KEY, staff_id VARCHAR(12) NULL, name VARCHAR(100) NOT NULL DEFAULT '', role VARCHAR(20) NOT NULL DEFAULT '', level VARCHAR(20) NULL, department VARCHAR(8) NULL, status VARCHAR(20) NOT NULL DEFAULT 'active', email VARCHAR(190) NOT NULL DEFAULT '', user_id INT NULL, assists INT NULL)");
$q("CREATE TABLE nations (id INT PRIMARY KEY, name VARCHAR(120), match_names VARCHAR(400) DEFAULT '', website VARCHAR(300) DEFAULT '', visitor_url VARCHAR(300) DEFAULT '', office VARCHAR(200) DEFAULT '', office_phone VARCHAR(40) DEFAULT '', office_email VARCHAR(190) DEFAULT '', time_zone VARCHAR(60) DEFAULT '', other_rules TEXT, verified_at DATETIME NULL)");
$q("INSERT INTO nations (id, name, match_names, office, website, other_rules) VALUES (1, 'The Hopi Tribe', 'Hopi Reservation', 'Hopi Cultural Preservation Office', 'https://www.hopi-nsn.gov', ''), (2, 'Navajo Nation', 'Navajo Nation Reservation', 'Navajo Tourism', 'https://www.discovernavajo.com', '')");
$acc = ['exec' => ['Test Executive', 'executive', '', 'general', 'check+staff-executive@traversence.com'], 'founder' => ['Test Founder', 'founder', '', 'owner', 'check+staff-founder@traversence.com'],
    'editor' => ['Ed Itor', 'editor', 'con', 'general', ''], 'staffcon' => ['Sam Staff', 'staff', 'con', 'general', ''], 'sales' => ['Sal Sales', 'staff', 'sal', 'general', ''], 'jason' => ['Faye Founder', 'founder', '', 'owner', '']];
@mkdir("$app/storage/sessions", 0700, true);
session_save_path("$app/storage/sessions"); session_name('traversence_session');
$i = 0;
foreach ($acc + ['member' => null] as $k => $a) {
    $i++;
    $pdo->prepare("INSERT INTO users (email, display_name, created_at) VALUES (?, ?, NOW())")->execute([$k . '@example.com', $a[0] ?? 'Mo Member']);
    $uid = (int) $pdo->lastInsertId(); $sid = 0;
    if ($a) { $pdo->prepare('INSERT INTO staff_accounts (staff_id, name, role, level, department, status, email, user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute([sprintf('TRV-%04d', $i), $a[0], $a[3], $a[1], $a[2], 'active', $a[4] ?: strtolower(str_replace(' ', '.', $a[0])) . '@traversence.com', $uid]); $sid = (int) $pdo->lastInsertId(); }
    if ($k === 'jason') continue;
    session_id('bench' . $k); session_start(); $_SESSION = ['user_id' => $uid, 'session_version' => 0, 'csrf_token' => str_repeat('a', 64)] + ($sid ? ['tv_staff' => $sid, 'tv_staff_auth' => ['id' => $sid, 'at' => time()]] : []); session_write_close();
}
echo "seeded\n";
