<?php

$p = $argv[1];
if (file_exists($p)) {
    throw new RuntimeException('Never overwrite database fixture');
}
$db = new PDO('sqlite:'.$p);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE authors(id INTEGER PRIMARY KEY,name TEXT NOT NULL);CREATE TABLE articles(id INTEGER PRIMARY KEY,author_id INTEGER NOT NULL,title TEXT NOT NULL,published_at TEXT NOT NULL,expires_at TEXT NOT NULL,metadata TEXT NOT NULL)');
$a = $db->prepare('INSERT INTO authors VALUES(?,?)');
for ($i = 1; $i <= 10; $i++) {
    $a->execute([$i, sprintf('Author %04d', $i)]);
}
$q = $db->prepare('INSERT INTO articles VALUES(?,?,?,?,?,?)');
for ($i = 1; $i <= 200; $i++) {
    $q->execute([$i, ($i - 1) % 10 + 1, sprintf('Article %04d', $i), '2024-01-02 03:04:05.123456', '2025-07-08 09:10:11.654321', json_encode(['rank' => $i % 7, 'active' => $i % 2 === 0], JSON_THROW_ON_ERROR)]);
}
echo hash_file('sha256', $p),"\n";
