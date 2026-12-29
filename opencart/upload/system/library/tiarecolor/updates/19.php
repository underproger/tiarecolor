<?php
// те саме, що sql/update-19.sql; виконує system/library/tiarecolor/updates.php
return array(
	'title' => '№19 від 29.12.2026: головна й демо-товари як були',
	'sql'   => <<<'TIARECOLOR_SQL'
-- Tiarecolor, оновлення 19 (29.12.2026): повертає зайве, що змінило оновлення 18. Об'єми, відтінки й фото лишаються.
-- Спершу файли, потім цей файл у phpMyAdmin (або кнопка «Оновити дані» в Дизайн → «Тема Tiarecolor»). Можна запускати повторно.
SET NAMES utf8mb4;

-- 1. Демо-товари знову на сайті. Дві демо-маски Color Mask лишаються прихованими: їх замінила одна картка на 9 кольорів
UPDATE oc_product SET status = 1, date_modified = NOW() WHERE status = 0 AND model IN ('FAN-CC-100', 'FAN-WONDER-FREQUENT-350', 'FAN-WONDER-FREQUENT-1000', 'FAN-WONDER-COLOR-LOCKER-350', 'FAN-WONDER-COLOR-LOCKER-1000', 'FAN-WONDER-NO-ORANGE-350', 'FAN-WONDER-NO-ORANGE-1000', 'RR-ARGAN-SHAMPOO-350', 'RR-ARGAN-SHAMPOO-1000', 'FAN-WONDER-NOURISHING-350', 'FAN-WONDER-NOURISHING-1000', 'FAN-ORO-THERAPY-MASK', 'RR-ARGAN-MASK-500', 'RR-ARGAN-MASK-1000', 'FAN-ORO-THERAPY-FLUID', 'RR-ARGAN-OIL', 'FAN-FAN-TOUCH');

-- 2. «Бестселери» на головній: ті самі позиції, що були; замість демо-маски — картка на 9 кольорів
SET @was = (SELECT CONCAT('[', GROUP_CONCAT(product_id ORDER BY FIELD(model, '8008277170565', 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML', 'COLOR-MASK-MASKA-TONUIUCHA-DLIA-ZHYVLENNIA-TA-ZVOLOZHENN', '8008277170619', '8008277170589', '8008277762449', '8008277762708', '8008277762814')), ']') FROM oc_product WHERE model IN ('8008277170565', 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML', 'COLOR-MASK-MASKA-TONUIUCHA-DLIA-ZHYVLENNIA-TA-ZVOLOZHENN', '8008277170619', '8008277170589', '8008277762449', '8008277762708', '8008277762814'));
SET @mask = (SELECT product_id FROM oc_product WHERE model = 'COLOR-MASK-MASKA-TONUIUCHA-DLIA-ZHYVLENNIA-TA-ZVOLOZHENN');
SET @hits = CONCAT('[10,1,', @mask, ',18,15,6,12,17]');
UPDATE oc_setting SET value = JSON_SET(value, '$.hits', JSON_EXTRACT(@hits, '$')) WHERE `key` = 'module_tiarecolor_settings' AND JSON_CONTAINS(value, @was, '$.hits') AND JSON_LENGTH(value, '$.hits') = 8;

-- 3. «З цим товаром часто купують»: прибрати пари, які додало оновлення 18
DELETE FROM oc_product_related WHERE product_id = (SELECT product_id FROM oc_product WHERE model = 'COLOR-MASK-MASKA-TONUIUCHA-DLIA-ZHYVLENNIA-TA-ZVOLOZHENN') AND related_id = (SELECT product_id FROM oc_product WHERE model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML');
DELETE FROM oc_product_related WHERE product_id = (SELECT product_id FROM oc_product WHERE model = '8008277765426') AND related_id = (SELECT product_id FROM oc_product WHERE model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML');
DELETE FROM oc_product_related WHERE product_id = (SELECT product_id FROM oc_product WHERE model = '8008277762449') AND related_id = (SELECT product_id FROM oc_product WHERE model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML');
DELETE FROM oc_product_related WHERE product_id = (SELECT product_id FROM oc_product WHERE model = '8008277762814') AND related_id = (SELECT product_id FROM oc_product WHERE model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML');
DELETE FROM oc_product_related WHERE product_id = (SELECT product_id FROM oc_product WHERE model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML') AND related_id = (SELECT product_id FROM oc_product WHERE model = 'COLOR-MASK-MASKA-TONUIUCHA-DLIA-ZHYVLENNIA-TA-ZVOLOZHENN');
DELETE FROM oc_product_related WHERE product_id = (SELECT product_id FROM oc_product WHERE model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML') AND related_id = (SELECT product_id FROM oc_product WHERE model = '8008277765433');
DELETE FROM oc_product_related WHERE product_id = (SELECT product_id FROM oc_product WHERE model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML') AND related_id = (SELECT product_id FROM oc_product WHERE model = '8008277762449');
DELETE FROM oc_product_related WHERE product_id = (SELECT product_id FROM oc_product WHERE model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML') AND related_id = (SELECT product_id FROM oc_product WHERE model = '8008277762814');
DELETE FROM oc_product_related WHERE product_id = (SELECT product_id FROM oc_product WHERE model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML') AND related_id = (SELECT product_id FROM oc_product WHERE model = '8008277170589');
DELETE FROM oc_product_related WHERE product_id = (SELECT product_id FROM oc_product WHERE model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML') AND related_id = (SELECT product_id FROM oc_product WHERE model = '8008277170619');
DELETE FROM oc_product_related WHERE product_id = (SELECT product_id FROM oc_product WHERE model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML') AND related_id = (SELECT product_id FROM oc_product WHERE model = '8008277170565');
DELETE FROM oc_product_related WHERE product_id = (SELECT product_id FROM oc_product WHERE model = '8008277170589') AND related_id = (SELECT product_id FROM oc_product WHERE model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML');
DELETE FROM oc_product_related WHERE product_id = (SELECT product_id FROM oc_product WHERE model = '8008277170619') AND related_id = (SELECT product_id FROM oc_product WHERE model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML');
DELETE FROM oc_product_related WHERE product_id = (SELECT product_id FROM oc_product WHERE model = '8008277170565') AND related_id = (SELECT product_id FROM oc_product WHERE model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML');

-- 4. Дати додавання — як після імпорту
SET @day = (SELECT date_added FROM oc_product WHERE model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML');
UPDATE oc_product SET date_added = @day, date_modified = NOW() WHERE date_added <> @day AND model IN ('COLOR-MASK-MASKA-TONUIUCHA-DLIA-ZHYVLENNIA-TA-ZVOLOZHENN', '8008277766362', '8008277766386', '8008277766348', '8008277765976', '8008277765990', '8008277766027', '8008277766058', '8008277762708', '8008277762449', '8032947861460', '8008277762791');

-- 5. Тестовий товар на 1 грн
SET @t = (SELECT product_id FROM oc_product WHERE model = 'TC-TEST');
DELETE FROM oc_cart WHERE product_id = @t;
DELETE FROM oc_product_description WHERE product_id = @t;
DELETE FROM oc_product_to_store WHERE product_id = @t;
DELETE FROM oc_seo_url WHERE query = CONCAT('product_id=', @t);
DELETE FROM oc_product WHERE model = 'TC-TEST';

-- 6. Товар без ціни кладеться в кошик звичайною кнопкою
DELETE FROM oc_event WHERE action = 'extension/tiarecolor/event/cartadd';

-- 7. Лічильники фільтрів порахувати заново
DELETE FROM oc_ocfilter_cache;
TIARECOLOR_SQL
);
