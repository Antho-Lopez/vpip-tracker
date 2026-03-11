<?php
// -------------------------------------------------------
//  Point d'entrée principal : traite un fichier complet
// -------------------------------------------------------
function parseAndInsertFile(string $rawContent, PDO $pdo): array {
    $stats = ['inserted' => 0, 'skipped' => 0, 'errors' => []];

    // Normalisation des fins de ligne
    $content = str_replace("\r\n", "\n", $rawContent);
    $content = str_replace("\r",   "\n", $content);

    // Découpage en blocs de mains (séparateur "---…---")
    $blocks = preg_split('/\n-{3,}\n/', trim($content));

    foreach ($blocks as $block) {
        $block = trim($block);
        if (empty($block)) continue;

        try {
            $hand = parseHand($block);
            if (!$hand) continue;

            // Duplication : on ignore les mains déjà en base
            $chk = $pdo->prepare('SELECT 1 FROM hands WHERE hand_id = ? LIMIT 1');
            $chk->execute([$hand['hand_id']]);
            if ($chk->fetch()) {
                $stats['skipped']++;
                continue;
            }

            $pdo->beginTransaction();
            insertHand($hand, $pdo);
            $pdo->commit();
            $stats['inserted']++;

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $stats['errors'][] = 'Hand ' . ($hand['hand_id'] ?? '?') . ' : ' . $e->getMessage();
        }
    }

    return $stats;
}

// -------------------------------------------------------
//  Analyse d'un bloc de main
// -------------------------------------------------------
function parseHand(string $block): ?array {
    // --- HEADER ---
    if (!preg_match('/Hand ID:\s*(\S+)/', $block, $m)) return null;
    $hand = ['hand_id' => $m[1]];

    preg_match('/Game ID:\s*(\S+)/',                          $block, $m) && $hand['game_id']   = $m[1];
    preg_match('/Game Name:\s*(.+)/m',                        $block, $m) && $hand['game_name'] = trim($m[1]);
    preg_match('/Table ID:\s*(\S+)/',                         $block, $m) && $hand['table_id']  = $m[1];
    preg_match('/Game Type:\s*(.+)/m',                        $block, $m) && $hand['game_type'] = trim($m[1]);
    preg_match('/Game Mode:\s*(.+)/m',                        $block, $m) && $hand['game_mode'] = trim($m[1]);
    preg_match('/Buy In:\s*(.+)/m',                           $block, $m) && $hand['buy_in']    = trim($m[1]);

    // Date : "2026-03-06 18:44:32 (UTC)" → on garde YYYY-MM-DD HH:MM:SS
    $hand['datetime'] = '';
    if (preg_match('/Date & Time:\s*(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})/', $block, $m)) {
        $hand['datetime'] = $m[1];
    }

    $hand['ante']      = preg_match('/Ante:\s*(\d+)/',       $block, $m) ? (int)$m[1] : 0;
    $hand['total_pot'] = preg_match('/Total Pot:\s*(\d+)/',  $block, $m) ? (int)$m[1] : 0;
    $hand['rake']      = preg_match('/Rake:\s*(\d+)/',       $block, $m) ? (int)$m[1] : 0;
    $hand['sb'] = $hand['bb'] = 0;
    if (preg_match('/Blinds:\s*(\d+)\/(\d+)/', $block, $m)) {
        $hand['sb'] = (int)$m[1];
        $hand['bb'] = (int)$m[2];
    }

    // --- PLAYERS ---
    $hand['players'] = [];
    // Section entre *** PLAYERS *** et la prochaine section ***
    if (preg_match('/\*\*\* PLAYERS \*\*\*(.*?)(?=\*\*\*)/s', $block, $m)) {
        foreach (explode("\n", $m[1]) as $line) {
            $line = trim($line);
            if (empty($line)) continue;

            // Ex: "Seat 6: Antho_Junior (13346, €2.25 bounty) [BTN Hero]"
            //     "Seat 1: estebanh221 (50355)"
            if (!preg_match('/^Seat\s+(\d+):\s+(\S+)\s+\((\d+)/', $line, $pm)) continue;

            $seat   = (int)$pm[1];
            $player = $pm[2];
            $stack  = (int)$pm[3];

            // Tags entre crochets (BTN, SB, BB, Hero)
            $tags = '';
            if (preg_match('/\[([^\]]+)\]\s*$/', $line, $tm)) $tags = $tm[1];

            $is_hero  = (stripos($tags, 'Hero') !== false) ? 1 : 0;
            $position = null;
            if      (stripos($tags, 'BTN') !== false) $position = 'BTN';
            elseif  (stripos($tags, 'SB')  !== false) $position = 'SB';
            elseif  (stripos($tags, 'BB')  !== false) $position = 'BB';

            $hand['players'][] = compact('seat', 'player', 'stack', 'is_hero', 'position');
        }
    }

    // --- PREFLOP ACTIONS ---
    $hand['preflop_actions'] = [];
    if (preg_match('/\*\*\* PRE-FLOP \*\*\*(.*?)(?=\*\*\*)/s', $block, $m)) {
        $order = 0;
        foreach (explode("\n", $m[1]) as $line) {
            $line = trim($line);
            if (empty($line)) continue;

            // Format : "18:44:32 - PlayerName: Action desc"
            if (!preg_match('/^\d{2}:\d{2}:\d{2} - (.+?):\s+(.+)$/', $line, $am)) continue;

            $player = $am[1];
            $str    = $am[2];
            $action = null;
            $amount = 0;

            if      (preg_match('/^Posts Ante (\d+)/i',                $str, $mm)) { $action = 'Post_Ante'; $amount = (int)$mm[1]; }
            elseif  (preg_match('/^Posts SB (\d+)/i',                  $str, $mm)) { $action = 'Post_SB';   $amount = (int)$mm[1]; }
            elseif  (preg_match('/^Posts BB (\d+)/i',                  $str, $mm)) { $action = 'Post_BB';   $amount = (int)$mm[1]; }
            elseif  (preg_match('/^Raises? to (\d+) and is all.in/i',  $str, $mm)) { $action = 'Raise';     $amount = (int)$mm[1]; }
            elseif  (preg_match('/^Calls? (\d+) and is all.in/i',      $str, $mm)) { $action = 'Call';      $amount = (int)$mm[1]; }
            elseif  (preg_match('/^Raises? to (\d+)/i',                $str, $mm)) { $action = 'Raise';     $amount = (int)$mm[1]; }
            elseif  (preg_match('/^Calls? (\d+)/i',                    $str, $mm)) { $action = 'Call';      $amount = (int)$mm[1]; }
            elseif  (preg_match('/^Bets? (\d+)/i',                     $str, $mm)) { $action = 'Bet';       $amount = (int)$mm[1]; }
            elseif  (stripos($str, 'Fold')   === 0)                               { $action = 'Fold';   }
            elseif  (stripos($str, 'Check')  === 0)                               { $action = 'Check';  }

            if ($action !== null) {
                $hand['preflop_actions'][] = [
                    'player'       => $player,
                    'action'       => $action,
                    'amount'       => $amount,
                    'action_order' => $order++,
                ];
            }
        }
    }

    return $hand;
}

// -------------------------------------------------------
//  Insertion d'une main + mise à jour des stats
// -------------------------------------------------------
function insertHand(array $hand, PDO $pdo): void {

    // 1. Table hands
    $pdo->prepare('
        INSERT INTO hands
            (hand_id, game_id, game_name, table_id, datetime,
             game_type, game_mode, buy_in, ante, sb, bb, total_pot, rake)
        VALUES
            (:hand_id, :game_id, :game_name, :table_id, :datetime,
             :game_type, :game_mode, :buy_in, :ante, :sb, :bb, :total_pot, :rake)
    ')->execute([
        'hand_id'   => $hand['hand_id'],
        'game_id'   => $hand['game_id']   ?? '',
        'game_name' => $hand['game_name'] ?? '',
        'table_id'  => $hand['table_id']  ?? '',
        'datetime'  => $hand['datetime']  ?? '',
        'game_type' => $hand['game_type'] ?? '',
        'game_mode' => $hand['game_mode'] ?? '',
        'buy_in'    => $hand['buy_in']    ?? '',
        'ante'      => $hand['ante'],
        'sb'        => $hand['sb'],
        'bb'        => $hand['bb'],
        'total_pot' => $hand['total_pot'],
        'rake'      => $hand['rake'],
    ]);

    // 2. Table hand_players
    $stmtHP = $pdo->prepare('
        INSERT INTO hand_players (hand_id, player, seat, stack, is_hero, position)
        VALUES (:hand_id, :player, :seat, :stack, :is_hero, :position)
    ');
    foreach ($hand['players'] as $p) {
        $stmtHP->execute([
            'hand_id'  => $hand['hand_id'],
            'player'   => $p['player'],
            'seat'     => $p['seat'],
            'stack'    => $p['stack'],
            'is_hero'  => $p['is_hero'],
            'position' => $p['position'],
        ]);
    }

    // 3. Table preflop_actions
    $stmtPA = $pdo->prepare('
        INSERT INTO preflop_actions (hand_id, player, action, amount, action_order)
        VALUES (:hand_id, :player, :action, :amount, :action_order)
    ');
    foreach ($hand['preflop_actions'] as $a) {
        $stmtPA->execute([
            'hand_id'      => $hand['hand_id'],
            'player'       => $a['player'],
            'action'       => $a['action'],
            'amount'       => $a['amount'],
            'action_order' => $a['action_order'],
        ]);
    }

    // 4. player_stats (UPSERT)
    computeAndUpdateStats($hand, $pdo);
}

// -------------------------------------------------------
//  Calcul VPIP / PFR pour chaque joueur de la main
// -------------------------------------------------------
function computeAndUpdateStats(array $hand, PDO $pdo): void {

    // Y a-t-il eu un raise dans cette main ?
    $hasRaise = false;
    foreach ($hand['preflop_actions'] as $a) {
        if ($a['action'] === 'Raise') { $hasRaise = true; break; }
    }

    // Map joueur → liste d'actions
    $playerActions = [];
    foreach ($hand['preflop_actions'] as $a) {
        $playerActions[$a['player']][] = $a['action'];
    }

    // Joueur BB
    $bbPlayer = null;
    foreach ($hand['players'] as $p) {
        if ($p['position'] === 'BB') { $bbPlayer = $p['player']; break; }
    }

    $stmt = $pdo->prepare('
        INSERT INTO player_stats
            (player, hands_dealt, vpip_opps, vpip_count, pfr_opps, pfr_count, is_hero)
        VALUES
            (:player, :hd, :vo, :vc, :po, :pc, :hero)
        ON DUPLICATE KEY UPDATE
            hands_dealt = hands_dealt + VALUES(hands_dealt),
            vpip_opps   = vpip_opps   + VALUES(vpip_opps),
            vpip_count  = vpip_count  + VALUES(vpip_count),
            pfr_opps    = pfr_opps    + VALUES(pfr_opps),
            pfr_count   = pfr_count   + VALUES(pfr_count),
            is_hero     = GREATEST(is_hero, VALUES(is_hero))
    ');

    foreach ($hand['players'] as $p) {
        $player = $p['player'];
        $isBB   = ($player === $bbPlayer);
        $acts   = $playerActions[$player] ?? [];

        // Opportunité VPIP/PFR :
        //   - tout le monde SAUF le BB quand personne n'a raised (il peut checker gratuitement)
        $hasOpp = !($isBB && !$hasRaise);

        $vpip = 0;
        $pfr  = 0;
        foreach ($acts as $a) {
            if (in_array($a, ['Call', 'Raise'])) $vpip = 1;
            if ($a === 'Raise')                  $pfr  = 1;
        }

        $stmt->execute([
            'player' => $player,
            'hd'     => 1,
            'vo'     => $hasOpp ? 1 : 0,
            'vc'     => ($hasOpp && $vpip) ? 1 : 0,
            'po'     => $hasOpp ? 1 : 0,
            'pc'     => ($hasOpp && $pfr)  ? 1 : 0,
            'hero'   => $p['is_hero'],
        ]);
    }
}
