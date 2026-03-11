<?php

session_start();
require_once __DIR__ . '/db.php';

$pdo = getDB();

// Récupération du résultat d'upload (si redirection depuis upload.php)
$uploadResult = null;
if (isset($_SESSION['upload_result'])) {
    $uploadResult = $_SESSION['upload_result'];
    unset($_SESSION['upload_result']);
}

// -------------------------------------------------------
//  Requête stats joueurs
// -------------------------------------------------------
$players = [];
try {
    $sql = "
        SELECT
            ps.player,
            ps.is_hero,
            ps.hands_dealt,
            ps.vpip_opps,
            ps.vpip_count,
            ps.pfr_opps,
            ps.pfr_count,
            CASE
                WHEN ps.vpip_opps > 0
                THEN ROUND(ps.vpip_count * 100.0 / ps.vpip_opps, 1)
                ELSE NULL
            END AS vpip,
            CASE
                WHEN ps.pfr_opps > 0
                THEN ROUND(ps.pfr_count * 100.0 / ps.pfr_opps, 1)
                ELSE NULL
            END AS pfr,
            (
                SELECT MAX(h.datetime)
                FROM   hand_players hp1
                JOIN   hand_players hp2
                       ON  hp1.hand_id  = hp2.hand_id
                       AND hp2.is_hero  = 1
                JOIN   hands h ON h.hand_id = hp1.hand_id
                WHERE  hp1.player = ps.player
            ) AS last_confrontation
        FROM  player_stats ps
        WHERE ps.hands_dealt > 9
            AND NOT (ps.vpip_count = 0 AND ps.pfr_count = 0 AND ps.is_hero = 0)
        ORDER BY ps.is_hero DESC, ps.hands_dealt DESC
    ";
    $players = $pdo->query($sql)->fetchAll();
} catch (PDOException $e) {
    // La base existe mais les tables n'ont peut-être pas encore été créées
    $dbError = $e->getMessage();
}

// Nombre total de mains en base
$totalHands = 0;
try {
    $totalHands = (int)$pdo->query('SELECT COUNT(*) FROM hands')->fetchColumn();
} catch (PDOException $e) {}

// -------------------------------------------------------
//  Helpers d'affichage
// -------------------------------------------------------
function vpipColor(float $v): string {
    if ($v < 15) return '#64b5f6';   // bleu - très tight
    if ($v < 22) return '#81c784';   // vert - tight normal
    if ($v < 30) return '#fff176';   // jaune - loose normal
    if ($v < 40) return '#ffb74d';   // orange - loose
    return '#ef5350';                // rouge - très loose
}
function pfrColor(float $v): string {
    if ($v < 8)  return '#64b5f6';
    if ($v < 15) return '#81c784';
    if ($v < 22) return '#fff176';
    if ($v < 30) return '#ffb74d';
    return '#ef5350';
}
function fmtDate(?string $dt): string {
    if (!$dt) return '-';
    return date('d/m/Y H:i', strtotime($dt));
}

// -------------------------------------------------------
//  Détection de profil joueur
//  Algorithme : on score chaque profil par la distance
//  normalisée VPIP+PFR à son centre. Si plusieurs profils
//  sont "dans les clous", on choisit le plus centré.
//  Si aucun ne matche, on prend le moins éloigné.
// -------------------------------------------------------
const PROFILES = [
    'nit'             => ['vpip' => [6,  16], 'pfr' => [4,  14], 'label' => 'NIT'],
    'weak-tight'      => ['vpip' => [14, 19], 'pfr' => [10, 15], 'label' => 'Weak Tight'],
    'tag'             => ['vpip' => [18, 24], 'pfr' => [15, 20], 'label' => 'TAG'],
    'reg-fish'        => ['vpip' => [20, 27], 'pfr' => [13, 22], 'label' => 'Reg Fish'],
    'lag'             => ['vpip' => [26, 35], 'pfr' => [22, 30], 'label' => 'LAG'],
    'fish-p'          => ['vpip' => [29, 52], 'pfr' => [1,  10], 'label' => 'Fish Passif'],
    'fish-a'          => ['vpip' => [30, 55], 'pfr' => [20, 45], 'label' => 'Fish Agro'],
    'calling-station' => ['vpip' => [33, 60], 'pfr' => [0,  11], 'label' => 'Station'],
    'maniaque'        => ['vpip' => [60,100], 'pfr' => [50, 90], 'label' => 'Maniaque'],
];

function getProfile(?float $vpip, ?float $pfr): ?array {
    if ($vpip === null || $pfr === null) return null;

    $bestKey   = null;
    $bestScore = PHP_FLOAT_MAX;

    foreach (PROFILES as $key => $p) {
        [$vMin, $vMax] = $p['vpip'];
        [$pMin, $pMax] = $p['pfr'];

        $vMid = ($vMin + $vMax) / 2;
        $pMid = ($pMin + $pMax) / 2;

        // Distance normalisée au centre (0 = parfaitement centré)
        $vRange = max(1, $vMax - $vMin);
        $pRange = max(1, $pMax - $pMin);
        $vDist  = abs($vpip - $vMid) / $vRange;
        $pDist  = abs($pfr  - $pMid) / $pRange;

        // Bonus si les deux stats sont dans la plage (score réduit)
        $inV = ($vpip >= $vMin && $vpip <= $vMax);
        $inP = ($pfr  >= $pMin && $pfr  <= $pMax);
        $score = $vDist + $pDist;
        if (!$inV) $score += 2.0;   // pénalité si hors plage VPIP
        if (!$inP) $score += 2.0;   // pénalité si hors plage PFR

        if ($score < $bestScore) {
            $bestScore = $score;
            $bestKey   = $key;
        }
    }

    return $bestKey ? ['key' => $bestKey, 'label' => PROFILES[$bestKey]['label']] : null;
}

function profileStyle(string $key): string {
    return match($key) {
        'nit'             => 'background:#1a3a5c;color:#64b5f6;border-color:#64b5f633',
        'weak-tight'      => 'background:#1a3d44;color:#4dd0e1;border-color:#4dd0e133',
        'tag'             => 'background:#1a3a2a;color:#81c784;border-color:#81c78433',
        'reg-fish'        => 'background:#2d3a1a;color:#aed581;border-color:#aed58133',
        'lag'             => 'background:#3a3a1a;color:#fff176;border-color:#fff17633',
        'fish-p'          => 'background:#3a2a1a;color:#ffb74d;border-color:#ffb74d33',
        'fish-a'          => 'background:#3a221a;color:#ff8a65;border-color:#ff8a6533',
        'calling-station' => 'background:#3a1e1e;color:#ef5350;border-color:#ef535033',
        'maniaque'        => 'background:#2d1a3a;color:#ce93d8;border-color:#ce93d833',
        default           => 'background:#1c2330;color:#8b949e;border-color:#30363d',
    };
}
?>
<!DOCTYPE html>
<html lang="fr">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <link rel="icon" type="image/png" href="img/white-spade.png">
        <link rel="stylesheet" type="text/css" href="style/style.css">
        <title>VPIP Tracker - Betclic Analyzer</title>
    </head>

    <body>
        <!-- ================================================================
        HEADER
        ================================================================ -->
        <header class="site-header">
            <div class="inner">
                <div>
                    <div class="logo">♠ VPIP<span>Tracker</span></div>
                    <div class="subtitle">Betclic Hand History Analyzer</div>
                </div>
                <div class="badge-hands">
                    <b><?= number_format($totalHands) ?></b> main<?= $totalHands > 1 ? 's' : '' ?> en base
                </div>
            </div>
        </header>

        <div class="container">

            <!-- ================================================================
            UPLOAD CARD
            ================================================================ -->
            <div class="upload-card">
                <h2>Importer des fichiers Hand History</h2>
                <form action="upload.php" method="POST" enctype="multipart/form-data" id="upload-form">
                    <div class="upload-row">
                        <label class="file-label" for="hand_files">
                            📄&nbsp; Sélectionner fichier(s) .txt Betclic&hellip;
                            <input type="file" id="hand_files" name="hand_files[]"
                                accept=".txt,text/plain" multiple>
                        </label>
                        <button type="submit" class="btn-upload">⬆ Importer</button>
                    </div>
                    <div id="file-name"></div>
                </form>
            </div>

            <?php if ($uploadResult): ?>
            <!-- ================================================================
            RÉSULTAT D'IMPORT
            ================================================================ -->
            <?php if ($uploadResult['inserted'] > 0): ?>
            <div class="alert alert-success">
                ✅ <strong><?= $uploadResult['inserted'] ?></strong> nouvelle<?= $uploadResult['inserted'] > 1 ? 's' : '' ?> main<?= $uploadResult['inserted'] > 1 ? 's' : '' ?> importée<?= $uploadResult['inserted'] > 1 ? 's' : '' ?> avec succès
                <?php if ($uploadResult['skipped'] > 0): ?> &nbsp;·&nbsp; <?= $uploadResult['skipped'] ?> doublon<?= $uploadResult['skipped'] > 1 ? 's' : '' ?> ignoré<?= $uploadResult['skipped'] > 1 ? 's' : '' ?><?php endif; ?>
                depuis <?= $uploadResult['files'] ?> fichier<?= $uploadResult['files'] > 1 ? 's' : '' ?>.
            </div>
            <?php elseif ($uploadResult['skipped'] > 0 && empty($uploadResult['errors'])): ?>
            <div class="alert alert-warn">
                ⚠️ Tous les fichiers importés (<strong><?= $uploadResult['skipped'] ?></strong> mains) étaient déjà présents en base — aucune nouvelle main ajoutée.
            </div>
            <?php elseif (!empty($uploadResult['errors'])): ?>
            <div class="alert alert-error">
                ❌ Aucune main importée. Erreur(s) détectée(s) :
                <ul><?php foreach ($uploadResult['errors'] as $err): ?>
                    <li><?= htmlspecialchars($err) ?></li>
                <?php endforeach; ?></ul>
            </div>
            <?php endif; ?>
            <?php endif; ?>

            <?php if (isset($dbError)): ?>
            <div class="alert alert-error">
                ❌ <strong>Erreur base de données :</strong> <?= htmlspecialchars($dbError) ?><br>
                Avez-vous bien exécuté <code>schema.sql</code> dans phpMyAdmin ?
            </div>
            <?php endif; ?>

            <?php if (empty($players) && !isset($dbError)): ?>
            <!-- ================================================================
            ÉTAT VIDE (aucune donnée)
            ================================================================ -->
            <div class="empty-state">
                <div class="icon">🃏</div>
                <h3>Aucune statistique disponible</h3>
                <p>Importez vos fichiers hand history Betclic (.txt) ci-dessus<br>pour commencer l'analyse.</p>
            </div>

            <?php else: ?>
            <!-- ================================================================
            BARRE DE RECHERCHE
            ================================================================ -->
            <div class="search-wrap">
                <div class="search-input-wrap">
                    <span class="search-icon">🔍</span>
                    <input type="text" id="search-input"
                        placeholder="Rechercher un joueur…"
                        autocomplete="off" spellcheck="false">
                </div>
                <div class="search-count">
                    <b id="count-visible"><?= count($players) ?></b> / <?= count($players) ?> joueur<?= count($players) > 1 ? 's' : '' ?>
                </div>
            </div>
            
            <!-- Légende profils -->
            <div class="legend">
                <strong style="color:var(--muted)">Profils :</strong>
                <span class="legend-item"><span class="profile-badge" style="background:#1a3a5c;color:#64b5f6;border:1px solid #64b5f633">NIT</span></span>
                <span class="legend-item"><span class="profile-badge" style="background:#1a3d44;color:#4dd0e1;border:1px solid #4dd0e133">Weak Tight</span></span>
                <span class="legend-item"><span class="profile-badge" style="background:#1a3a2a;color:#81c784;border:1px solid #81c78433">TAG</span></span>
                <span class="legend-item"><span class="profile-badge" style="background:#2d3a1a;color:#aed581;border:1px solid #aed58133">Reg Fish</span></span>
                <span class="legend-item"><span class="profile-badge" style="background:#3a3a1a;color:#fff176;border:1px solid #fff17633">LAG</span></span>
                <span class="legend-item"><span class="profile-badge" style="background:#3a2a1a;color:#ffb74d;border:1px solid #ffb74d33">Fish Passif</span></span>
                <span class="legend-item"><span class="profile-badge" style="background:#3a221a;color:#ff8a65;border:1px solid #ff8a6533">Fish Agro</span></span>
                <span class="legend-item"><span class="profile-badge" style="background:#3a1e1e;color:#ef5350;border:1px solid #ef535033">Station</span></span>
                <span class="legend-item"><span class="profile-badge" style="background:#2d1a3a;color:#ce93d8;border:1px solid #ce93d833">Maniaque</span></span>
            </div>

            <!-- ================================================================
            TABLEAU DE STATS
            ================================================================ -->
            <div class="table-wrap">
                <table id="stats-table">
                    <thead>
                        <tr>
                            <th data-col="player"    class="sorted" data-dir="asc">Joueur <span class="sort-arrow">▲</span></th>
                            <th data-col="vpip">VPIP <span class="sort-arrow">↕</span></th>
                            <th data-col="pfr">PFR <span class="sort-arrow">↕</span></th>
                            <th data-col="profile">Profil <span class="sort-arrow">↕</span></th>
                            <th data-col="hands">Mains <span class="sort-arrow">↕</span></th>
                            <th data-col="date">Dernière confrontation <span class="sort-arrow">↕</span></th>
                        </tr>
                    </thead>
                    <tbody id="stats-body">
                    <?php foreach ($players as $row):
                        $vpip = $row['vpip'] !== null ? (float)$row['vpip'] : null;
                        $pfr  = $row['pfr']  !== null ? (float)$row['pfr']  : null;
                        $isHero = (bool)$row['is_hero'];
                        $lastDate = $row['last_confrontation'] ?? null;
                        $profile  = getProfile($vpip, $pfr);
                    ?>
                    <tr class="<?= $isHero ? 'hero-row' : '' ?>"
                        data-player="<?= htmlspecialchars(strtolower($row['player'])) ?>"
                        data-vpip="<?= $vpip ?? -1 ?>"
                        data-pfr="<?= $pfr ?? -1 ?>"
                        data-profile="<?= htmlspecialchars(strtolower($profile['label'] ?? '')) ?>"
                        data-hands="<?= (int)$row['hands_dealt'] ?>"
                        data-date="<?= htmlspecialchars($lastDate ?? '') ?>">

                        <!-- Joueur -->
                        <td>
                            <div class="player-cell">
                                <?php if ($isHero): ?>
                                <span class="hero-badge">Héro</span>
                                <?php endif; ?>
                                <span class="player-name"><?= htmlspecialchars($row['player']) ?></span>
                            </div>
                        </td>

                        <!-- VPIP -->
                        <td>
                            <?php if ($vpip !== null): ?>
                            <span class="stat-pill"
                                style="color:<?= vpipColor($vpip) ?>; border: 1px solid <?= vpipColor($vpip) ?>33;">
                                <?= number_format($vpip, 1) ?>%
                            </span>
                            <?php else: ?>
                            <span class="stat-null">-</span>
                            <?php endif; ?>
                        </td>

                        <!-- PFR -->
                        <td>
                            <?php if ($pfr !== null): ?>
                            <span class="stat-pill"
                                style="color:<?= pfrColor($pfr) ?>; border: 1px solid <?= pfrColor($pfr) ?>33;">
                                <?= number_format($pfr, 1) ?>%
                            </span>
                            <?php else: ?>
                            <span class="stat-null">-</span>
                            <?php endif; ?>
                        </td>

                        <!-- Profil -->
                        <td>
                            <?php if ($profile): ?>
                            <span class="profile-badge" style="<?= profileStyle($profile['key']) ?>">
                                <?= htmlspecialchars($profile['label']) ?>
                            </span>
                            <?php else: ?>
                            <span class="stat-null">-</span>
                            <?php endif; ?>
                        </td>

                        <!-- Mains -->
                        <td class="hands-count"><?= (int)$row['hands_dealt'] ?></td>

                        <!-- Dernière confrontation -->
                        <td class="date-cell"><?= fmtDate($lastDate) ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <div class="no-results" id="no-results" style="display:none;">
                    <div class="icon">🔍</div>
                    <p>Aucun joueur trouvé pour cette recherche.</p>
                </div>
            </div>

            <?php endif; ?>

        </div>
        
        <script src="script/script.js"></script>

    </body>
</html>