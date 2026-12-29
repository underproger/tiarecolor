<?php
// те саме, що sql/update-21.sql; виконує system/library/tiarecolor/updates.php
return array(
	'title' => '№21 від 29.12.2026: відповіді клієнта по каталогу (No Red, RR Line, Be Hair)',
	'sql'   => <<<'TIARECOLOR_SQL'
-- Tiarecolor, оновлення 21 (29.12.2026): відповіді клієнта по каталогу. Виконувати після оновлення 20 (кожен відтінок — окремий товар).
-- Зайві товари вимкнено, а не видалено. Повторний запуск нічого не псує.
SET NAMES utf8mb4;

-- 1. Fanola No Red: маска 350 мл (8008277761633) — звичайна No Red, а шампунь 350 мл (8008277765471) — Wonder No Red
UPDATE oc_product_description d JOIN oc_product p ON p.product_id = d.product_id SET d.name = 'Маска для нейтралізації червоного відтінку, 350 мл', d.meta_title = REPLACE(d.meta_title, 'NO RED WONDER Маска', 'Маска') WHERE p.model = '8008277761633';
UPDATE oc_product_description d JOIN oc_product p ON p.product_id = d.product_id SET d.name = 'NO RED WONDER Шампунь для нейтралізації червоного відтінку, 350 мл', d.meta_title = REPLACE(d.meta_title, 'Шампунь для нейтралізації', 'NO RED WONDER Шампунь для нейтралізації') WHERE p.model = '8008277765471' AND d.name NOT LIKE 'NO RED WONDER%';
-- такий самий шампунь стояв ще одним рядком без штрихкоду виробника
UPDATE oc_product SET status = 0, date_modified = NOW() WHERE model = '2077849510012';

-- 2. RR Line: відтінків 11/02 і 12/7 немає, їхні штрихкоди — у 11/2 і 12/8
SET @a = (SELECT MIN(p.product_id) FROM oc_product p JOIN oc_product_description d ON d.product_id = p.product_id WHERE d.name = 'RR Line Стійка крем-фарба для волосся 11/02, 100 мл');
SET @b = (SELECT MIN(p.product_id) FROM oc_product p JOIN oc_product_description d ON d.product_id = p.product_id WHERE d.name = 'RR Line Стійка крем-фарба для волосся 11/2, 100 мл');
UPDATE oc_product SET status = 0, model = 'RR-LINE-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-11-02-100-ML', sku = '', ean = '', date_modified = NOW() WHERE product_id = @a;
UPDATE oc_tiarecolor_unit SET ean = '' WHERE product_id = @a;
UPDATE oc_product SET model = '8008277169804', sku = '8008277169804', ean = '8008277169804', date_modified = NOW() WHERE product_id = @b;
UPDATE oc_tiarecolor_unit SET ean = '8008277169804' WHERE product_id = @b;
SET @a = (SELECT MIN(p.product_id) FROM oc_product p JOIN oc_product_description d ON d.product_id = p.product_id WHERE d.name = 'RR Line Стійка крем-фарба для волосся 12/7, 100 мл');
SET @b = (SELECT MIN(p.product_id) FROM oc_product p JOIN oc_product_description d ON d.product_id = p.product_id WHERE d.name = 'RR Line Стійка крем-фарба для волосся 12/8, 100 мл');
UPDATE oc_product SET status = 0, model = 'RR-LINE-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-12-7-100-ML', sku = '', ean = '', date_modified = NOW() WHERE product_id = @a;
UPDATE oc_tiarecolor_unit SET ean = '' WHERE product_id = @a;
UPDATE oc_product SET model = '8008277170497', sku = '8008277170497', ean = '8008277170497', date_modified = NOW() WHERE product_id = @b;
UPDATE oc_tiarecolor_unit SET ean = '8008277170497' WHERE product_id = @b;

-- 3. RR Line, освітлюючий порошок блакитний, 500 мл: одна позиція (другу вимкнено в оновленні 18)

-- 4. Be Hair, шампунь 300 мл: лишається «після фарбування», він і є меншим об'ємом шампуню «після фарбування» на 1000 мл
UPDATE oc_product SET status = 0, date_modified = NOW() WHERE model = 'SHAMPUN-Z-KERATYNOM-TA-KOLAHENOM-BE-COLOR-PH-5-5-300-ML';
UPDATE oc_tiarecolor_product t JOIN oc_product p ON p.product_id = t.product_id SET t.variant = '' WHERE p.model = 'SHAMPUN-Z-KERATYNOM-TA-KOLAHENOM-BE-COLOR-PH-5-5-300-ML';
INSERT INTO oc_tiarecolor_product (product_id, variant) SELECT product_id, 'Be-color шампунь pH 5.5' FROM oc_product WHERE model IN ('8008277312217', '8008277312200') ON DUPLICATE KEY UPDATE variant = 'Be-color шампунь pH 5.5';

-- лічильники фільтрів порахувати заново
DELETE FROM oc_ocfilter_cache;
TIARECOLOR_SQL
);
