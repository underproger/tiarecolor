-- Tiarecolor: оновлення бази №15 (правки клієнта 28.12, для сайту, де вже виконано update-14). Можна виконувати повторно. Префікс таблиць — oc_.
-- Товари з таблиць клієнта, замовлення, покупців і тексти, змінені в адмінці, не чіпає.
SET NAMES utf8mb4;

-- Фото за об'ємом: у демо-товарах із макета одне фото стояло на обох об'ємах. Воно лишається в того об'єму, який на знімку,
-- а в іншого — «Фото скоро буде», доки не завантажено його власне. Фото, завантажені в адмінці, не змінюються (шлях у них інший).
UPDATE oc_product p JOIN oc_product_description d ON (d.product_id=p.product_id) SET p.image='' WHERE p.image='catalog/tiarecolor/products/fanola-wonder-blue.webp' AND d.name LIKE '%, 1000 мл';
UPDATE oc_product p JOIN oc_product_description d ON (d.product_id=p.product_id) SET p.image='' WHERE p.image='catalog/tiarecolor/products/fanola-wonder-pink.webp' AND d.name LIKE '%, 1000 мл';
UPDATE oc_product p JOIN oc_product_description d ON (d.product_id=p.product_id) SET p.image='' WHERE p.image='catalog/tiarecolor/products/fanola-no-orange.webp' AND d.name LIKE '%, 350 мл';
UPDATE oc_product p JOIN oc_product_description d ON (d.product_id=p.product_id) SET p.image='' WHERE p.image='catalog/tiarecolor/products/rr-argan-shampoo.webp' AND d.name LIKE '%, 1000 мл';
UPDATE oc_product p JOIN oc_product_description d ON (d.product_id=p.product_id) SET p.image='' WHERE p.image='catalog/tiarecolor/products/fanola-wonder-orange.webp' AND d.name LIKE '%, 1000 мл';
UPDATE oc_product p JOIN oc_product_description d ON (d.product_id=p.product_id) SET p.image='' WHERE p.image='catalog/tiarecolor/products/rr-argan-mask.webp' AND d.name LIKE '%, 1000 мл';

-- «З цим товаром часто купують»: той об'єм, у якого є фото
SET @tc_a = (SELECT MIN(p.product_id) FROM oc_product p JOIN oc_product_description d ON (d.product_id=p.product_id) WHERE d.name LIKE 'Шампунь проти мідних відтінків Fanola Wonder No Orange%, 350 мл' AND p.image='');
SET @tc_b = (SELECT MIN(p.product_id) FROM oc_product p JOIN oc_product_description d ON (d.product_id=p.product_id) WHERE d.name LIKE 'Шампунь проти мідних відтінків Fanola Wonder No Orange%, 1000 мл' AND p.image<>'');
UPDATE IGNORE oc_product_related SET related_id=@tc_b WHERE related_id=@tc_a AND @tc_b IS NOT NULL;
