-- ============================================================
--  POKER STATS - Betclic Hand History Analyzer
--  Exécuter ce fichier dans phpMyAdmin
-- ============================================================

CREATE DATABASE IF NOT EXISTS vpip_tracker
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE vpip_tracker;

-- -------------------------------------------------------
-- Mains jouées
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS hands (
    hand_id     VARCHAR(64)  PRIMARY KEY,
    game_id     VARCHAR(64),
    game_name   VARCHAR(255),
    table_id    VARCHAR(64),
    datetime    VARCHAR(32),
    game_type   VARCHAR(64),
    game_mode   VARCHAR(64),
    buy_in      VARCHAR(32),
    ante        INT          DEFAULT 0,
    sb          INT          DEFAULT 0,
    bb          INT          DEFAULT 0,
    total_pot   INT          DEFAULT 0,
    rake        INT          DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------
-- Joueurs présents à chaque main
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS hand_players (
    id          INT          AUTO_INCREMENT PRIMARY KEY,
    hand_id     VARCHAR(64),
    player      VARCHAR(64),
    seat        INT,
    stack       INT,
    is_hero     TINYINT(1)   DEFAULT 0,   -- 1 = Hero
    position    VARCHAR(8),                -- BTN | SB | BB | NULL
    INDEX idx_hp_hand   (hand_id),
    INDEX idx_hp_player (player),
    INDEX idx_hp_hero   (is_hero)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------
-- Actions preflop
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS preflop_actions (
    id           INT         AUTO_INCREMENT PRIMARY KEY,
    hand_id      VARCHAR(64),
    player       VARCHAR(64),
    action       VARCHAR(16),  -- Fold | Call | Raise | Check | Bet | Post_Ante | Post_SB | Post_BB
    amount       INT          DEFAULT 0,
    action_order INT          DEFAULT 0,
    INDEX idx_pa_hand (hand_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------
-- Statistiques par joueur
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS player_stats (
    player       VARCHAR(64)  PRIMARY KEY,
    hands_dealt  INT          DEFAULT 0,   -- mains où le joueur est présent
    vpip_opps    INT          DEFAULT 0,   -- opportunités VPIP (exclu BB check gratuit)
    vpip_count   INT          DEFAULT 0,   -- fois où il a call/raise volontairement
    pfr_opps     INT          DEFAULT 0,   -- opportunités PFR (= vpip_opps)
    pfr_count    INT          DEFAULT 0,   -- fois où il a raise preflop
    is_hero      TINYINT(1)   DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
