-- Tiarecolor: оновлення бази №14 (для сайту, де вже виконано update-13). Можна виконувати повторно. Префікс таблиць — oc_.
-- Товари, замовлення, покупців і тексти, змінені в адмінці, не чіпає.
SET NAMES utf8mb4;

-- 1. Статті й рубрики блогу були закриті від пошуковиків (у ocStore «Індексація»: 1 — відкрито)
UPDATE oc_article SET noindex=1 WHERE noindex=0 AND article_id BETWEEN 201 AND 210;
UPDATE oc_blog_category SET noindex=1 WHERE noindex=0 AND blog_category_id BETWEEN 101 AND 105;

-- 2. На сторінці каталогу 24 товари замість 8 (кількість, задану вручну, не змінює)
UPDATE oc_setting SET value='24' WHERE store_id=0 AND `key`='theme_default_product_limit' AND value='8';

-- 3. Кнопки в статтях блогу ведуть одразу в розділ, без зайвого перенаправлення
UPDATE oc_tiarecolor_article SET cta_link='farbuvannia/okysnyky' WHERE cta_link='okysnyky';
UPDATE oc_article_description SET description=REPLACE(description,'href=&quot;okysnyky&quot;','href=&quot;farbuvannia/okysnyky&quot;') WHERE article_id BETWEEN 201 AND 210 AND description LIKE '%href=&quot;okysnyky&quot;%';
UPDATE oc_tiarecolor_article SET cta_link='dohliad/shampuni' WHERE cta_link='shampuni';
UPDATE oc_article_description SET description=REPLACE(description,'href=&quot;shampuni&quot;','href=&quot;dohliad/shampuni&quot;') WHERE article_id BETWEEN 201 AND 210 AND description LIKE '%href=&quot;shampuni&quot;%';
UPDATE oc_tiarecolor_article SET cta_link='dohliad/masky' WHERE cta_link='masky';
UPDATE oc_article_description SET description=REPLACE(description,'href=&quot;masky&quot;','href=&quot;dohliad/masky&quot;') WHERE article_id BETWEEN 201 AND 210 AND description LIKE '%href=&quot;masky&quot;%';

-- 4. У двох описах із таблиць клієнта загублено першу літеру
UPDATE oc_product_description SET description=REPLACE(description,'&gt;ормула збагачена','&gt;Формула збагачена') WHERE description LIKE '%&gt;ормула збагачена%';
UPDATE oc_product_description SET description=REPLACE(description,'&gt;еред процедурою','&gt;Перед процедурою') WHERE description LIKE '%&gt;еред процедурою%';
