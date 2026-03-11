<?php
// ============================================================
//  db.php  –  Singleton PDO
// ============================================================

require_once __DIR__ . '/config.php';

function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn     = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            die('<div style="font-family:monospace;color:#f44;padding:20px">
                <b>Erreur de connexion à la base de données :</b><br>
                ' . htmlspecialchars($e->getMessage()) . '<br><br>
                Vérifiez que :<br>
                1. WAMP est démarré (MySQL actif)<br>
                2. La base <b>' . DB_NAME . '</b> existe (exécutez schema.sql dans phpMyAdmin)<br>
                3. Les credentials dans <b>config.php</b> sont corrects
            </div>');
        }
    }
    return $pdo;
}
