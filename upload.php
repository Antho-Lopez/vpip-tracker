<?php
// ============================================================
//  upload.php  –  Traitement des fichiers hand history uploadés
// ============================================================

session_start();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/parser.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$pdo           = getDB();
$totalInserted = 0;
$totalSkipped  = 0;
$allErrors     = [];
$filesProcessed = 0;

if (!empty($_FILES['hand_files']['name'][0])) {
    $files = $_FILES['hand_files'];
    $count = is_array($files['name']) ? count($files['name']) : 1;

    for ($i = 0; $i < $count; $i++) {
        if ($files['error'][$i] !== UPLOAD_ERR_OK) {
            $allErrors[] = 'Erreur upload fichier "' . htmlspecialchars($files['name'][$i]) . '"';
            continue;
        }

        // Lecture + détection d'encodage
        $rawContent = file_get_contents($files['tmp_name'][$i]);
        if ($rawContent === false) {
            $allErrors[] = 'Impossible de lire "' . htmlspecialchars($files['name'][$i]) . '"';
            continue;
        }

        // Conversion en UTF-8 si besoin
        if (!mb_check_encoding($rawContent, 'UTF-8')) {
            $rawContent = mb_convert_encoding($rawContent, 'UTF-8', 'ISO-8859-1');
        }

        $result = parseAndInsertFile($rawContent, $pdo);

        $totalInserted += $result['inserted'];
        $totalSkipped  += $result['skipped'];
        $allErrors      = array_merge($allErrors, $result['errors']);
        $filesProcessed++;
    }
}

// Stockage du résultat en session pour affichage dans index.php
$_SESSION['upload_result'] = [
    'files'    => $filesProcessed,
    'inserted' => $totalInserted,
    'skipped'  => $totalSkipped,
    'errors'   => array_slice($allErrors, 0, 15), // max 15 erreurs affichées
];

header('Location: index.php');
exit;
