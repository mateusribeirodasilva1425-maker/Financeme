<?php
function db() {
  static $pdo = null;
  if ($pdo === null) {
    $pdo = new PDO('sqlite:' . __DIR__ . '/finance.db');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('PRAGMA foreign_keys = ON;');
  }
  return $pdo;
}
?>