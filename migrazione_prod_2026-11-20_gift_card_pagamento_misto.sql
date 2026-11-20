-- ============================================================================
-- Gift card pagabili in parte in euro + limiti d'acquisto  (20/11/2026)
-- Da eseguire in phpMyAdmin (scheda SQL) sul database di kmoney.it e di
-- kosmopay.it, UNA VOLTA SOLA per database, PRIMA di caricare il codice.
--
-- Solo colonne nuove con default neutri: dopo questo SQL il sito si comporta
-- ESATTAMENTE come prima (card al 100% in KY, nessun limite).
-- ============================================================================

-- 1) VERIFICA PRIMA (deve restituire 0 righe; se ne restituisce, NON eseguire il blocco 2)
SELECT COLUMN_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND ((TABLE_NAME = 'gift_card_products' AND COLUMN_NAME IN ('ky_percentage', 'purchase_limit_count', 'purchase_limit_period'))
    OR (TABLE_NAME = 'gift_card_orders'   AND COLUMN_NAME IN ('eur_charged_cents', 'payment_expires_at')));

-- 2) MODIFICA
ALTER TABLE gift_card_products
  ADD COLUMN ky_percentage TINYINT UNSIGNED NOT NULL DEFAULT 100,
  ADD COLUMN purchase_limit_count SMALLINT UNSIGNED NULL DEFAULT NULL,
  ADD COLUMN purchase_limit_period VARCHAR(12) NULL DEFAULT NULL;

ALTER TABLE gift_card_orders
  ADD COLUMN eur_charged_cents BIGINT UNSIGNED NOT NULL DEFAULT 0,
  ADD COLUMN payment_expires_at TIMESTAMP NULL DEFAULT NULL,
  ADD INDEX gift_card_orders_status_expires_idx (status, payment_expires_at);

-- 3) REGISTRA LA MIGRAZIONE (cosi' un futuro "migrate" non ci riprova)
INSERT INTO migrations (migration, batch)
SELECT '2026_11_20_100000_add_mixed_payment_and_limits_to_gift_cards',
       (SELECT COALESCE(MAX(m.batch), 0) FROM (SELECT batch FROM migrations) AS m)
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM (SELECT migration FROM migrations) AS x
    WHERE x.migration = '2026_11_20_100000_add_mixed_payment_and_limits_to_gift_cards'
);

-- 4) VERIFICA DOPO (deve restituire 5 righe)
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_DEFAULT, IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND ((TABLE_NAME = 'gift_card_products' AND COLUMN_NAME IN ('ky_percentage', 'purchase_limit_count', 'purchase_limit_period'))
    OR (TABLE_NAME = 'gift_card_orders'   AND COLUMN_NAME IN ('eur_charged_cents', 'payment_expires_at')));
