-- Tiarecolor: оновлення бази №10 (для сайту, де вже виконано install.sql і update-2…update-9).
-- Нове меню: розділ «Для майстрів» (категорії 3 рівні), нові підкатегорії з макета, «Техніка» → «Професійна техніка»,
-- порядок розділів під колонки мега-меню. Змінює лише стандартні назви/позиції з install.sql; нові категорії додає, якщо їх ще немає.
-- Налаштування теми, товари, покупців і замовлення не змінює. Можна виконувати повторно. Префікс таблиць: oc_.
SET NAMES utf8mb4;
SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION';

-- 1. Назви з макета (SEO-адреси лишаються). Лише якщо назву ще не міняли
UPDATE oc_category_description SET meta_title='Професійна техніка — купити в Україні | Tiarecolor' WHERE category_id=34 AND name='Техніка' AND meta_title='Техніка — купити в Україні | Tiarecolor';
UPDATE oc_category_description SET meta_description='Професійна техніка: оригінальна професійна косметика з доставкою по Україні. Спецціни для майстрів.' WHERE category_id=34 AND name='Техніка' AND meta_description='Техніка: оригінальна професійна косметика з доставкою по Україні. Спецціни для майстрів.';
UPDATE oc_category_description SET name='Професійна техніка' WHERE category_id=34 AND name='Техніка';
UPDATE oc_category_description SET meta_title='Засоби після фарбування — купити в Україні | Tiarecolor' WHERE category_id=32 AND name='Після фарбування' AND meta_title='Після фарбування — купити в Україні | Tiarecolor';
UPDATE oc_category_description SET meta_description='Засоби після фарбування: оригінальна професійна косметика з доставкою по Україні. Спецціни для майстрів.' WHERE category_id=32 AND name='Після фарбування' AND meta_description='Після фарбування: оригінальна професійна косметика з доставкою по Україні. Спецціни для майстрів.';
UPDATE oc_category_description SET name='Засоби після фарбування' WHERE category_id=32 AND name='Після фарбування';
UPDATE oc_category_description SET meta_title='Аксесуари для техніки — купити в Україні | Tiarecolor' WHERE category_id=42 AND name='Аксесуари' AND meta_title='Аксесуари — купити в Україні | Tiarecolor';
UPDATE oc_category_description SET meta_description='Аксесуари для техніки: оригінальна професійна косметика з доставкою по Україні. Спецціни для майстрів.' WHERE category_id=42 AND name='Аксесуари' AND meta_description='Аксесуари: оригінальна професійна косметика з доставкою по Україні. Спецціни для майстрів.';
UPDATE oc_category_description SET name='Аксесуари для техніки' WHERE category_id=42 AND name='Аксесуари';

-- 2. Порядок розділів = колонки мега-меню: [Догляд, Стайлінг] [Фарбування, Брови та вії] [Професійна техніка, Щітки]. Лише якщо порядок ще стандартний
SET @tc_sorted = (SELECT GROUP_CONCAT(CONCAT(category_id,':',sort_order) ORDER BY category_id) FROM oc_category WHERE category_id IN (1,10,19,25,34,43) AND parent_id=0);
UPDATE oc_category SET sort_order=3 WHERE category_id=25 AND parent_id=0 AND @tc_sorted='1:1,10:3,19:5,25:2,34:4,43:6';
UPDATE oc_category SET sort_order=2 WHERE category_id=10 AND parent_id=0 AND @tc_sorted='1:1,10:3,19:5,25:2,34:4,43:6';
UPDATE oc_category SET sort_order=5 WHERE category_id=34 AND parent_id=0 AND @tc_sorted='1:1,10:3,19:5,25:2,34:4,43:6';
UPDATE oc_category SET sort_order=6 WHERE category_id=19 AND parent_id=0 AND @tc_sorted='1:1,10:3,19:5,25:2,34:4,43:6';
UPDATE oc_category SET sort_order=4 WHERE category_id=43 AND parent_id=0 AND @tc_sorted='1:1,10:3,19:5,25:2,34:4,43:6';
-- розділи більше не стоять окремими пунктами головного меню (замість них «Готові рішення», «Для майстрів», «Бестселери», «Навчання»)
UPDATE oc_category SET top=0 WHERE category_id IN (25,10,34) AND parent_id=0;

-- 3. Нові підкатегорії; старі, що стоять після них, зсуваються вниз
UPDATE oc_category SET sort_order=9 WHERE category_id=33 AND sort_order=8;
UPDATE oc_category SET sort_order=9 WHERE category_id=41 AND sort_order=7;
UPDATE oc_category SET sort_order=10 WHERE category_id=42 AND sort_order=8;
SET @tc_p = (SELECT category_id FROM oc_category WHERE category_id=25 LIMIT 1);
-- Захист під час фарбування
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_p,0,1,8,1,NOW(),NOW() FROM DUAL WHERE @tc_p IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='zakhyst-pid-chas-farbuvannia');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Захист під час фарбування','','Захист під час фарбування — купити в Україні | Tiarecolor','Захист під час фарбування: оригінальна професійна косметика з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_p AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_p) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'zakhyst-pid-chas-farbuvannia' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_new = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='zakhyst-pid-chas-farbuvannia' AND query LIKE 'category_id=%' LIMIT 1));
SET @tc_p = (SELECT category_id FROM oc_category WHERE category_id=34 LIMIT 1);
-- Електробігуді
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_p,0,1,7,1,NOW(),NOW() FROM DUAL WHERE @tc_p IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='elektrobihudi');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Електробігуді','','Електробігуді — купити в Україні | Tiarecolor','Електробігуді: оригінальна професійна косметика з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_p AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_p) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'elektrobihudi' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_new = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='elektrobihudi' AND query LIKE 'category_id=%' LIMIT 1));
SET @tc_p = (SELECT category_id FROM oc_category WHERE category_id=34 LIMIT 1);
-- Дорожня техніка
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_p,0,1,8,1,NOW(),NOW() FROM DUAL WHERE @tc_p IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='dorozhnia-tekhnika');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Дорожня техніка','','Дорожня техніка — купити в Україні | Tiarecolor','Дорожня техніка: оригінальна професійна косметика з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_p AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_p) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'dorozhnia-tekhnika' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_new = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='dorozhnia-tekhnika' AND query LIKE 'category_id=%' LIMIT 1));

-- 4. «Для майстрів»: корінь → групи → пункти
SET @tc_zero = 0;
-- Для майстрів
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_zero,0,1,7,1,NOW(),NOW() FROM DUAL WHERE @tc_zero IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='tovary-dlia-maistriv');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Для майстрів','&lt;p&gt;Професійні засоби, інструменти, одяг і витратні матеріали для перукарів і колористів.&lt;/p&gt;','Для майстрів — купити в Україні | Tiarecolor','Для майстрів: професійні товари для перукарів і колористів з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_zero AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_zero) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'tovary-dlia-maistriv' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_root = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='tovary-dlia-maistriv' AND query LIKE 'category_id=%' LIMIT 1));
-- Спеціальні продукти
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_root,0,1,1,1,NOW(),NOW() FROM DUAL WHERE @tc_root IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='spetsialni-produkty');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Спеціальні продукти','','Спеціальні продукти — купити в Україні | Tiarecolor','Спеціальні продукти: професійні товари для перукарів і колористів з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_root AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_root) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'spetsialni-produkty' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_group = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='spetsialni-produkty' AND query LIKE 'category_id=%' LIMIT 1));
-- Нейтралізація небажаного ФО
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_group,0,1,1,1,NOW(),NOW() FROM DUAL WHERE @tc_group IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='neitralizatsiia-nebazhanoho-fo');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Нейтралізація небажаного ФО','','Нейтралізація небажаного ФО — купити в Україні | Tiarecolor','Нейтралізація небажаного ФО: професійні товари для перукарів і колористів з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_group AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_group) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'neitralizatsiia-nebazhanoho-fo' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_item = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='neitralizatsiia-nebazhanoho-fo' AND query LIKE 'category_id=%' LIMIT 1));
-- Хелатне миття
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_group,0,1,2,1,NOW(),NOW() FROM DUAL WHERE @tc_group IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='khelatne-myttia');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Хелатне миття','','Хелатне миття — купити в Україні | Tiarecolor','Хелатне миття: професійні товари для перукарів і колористів з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_group AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_group) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'khelatne-myttia' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_item = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='khelatne-myttia' AND query LIKE 'category_id=%' LIMIT 1));
-- Глибоке очищення
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_group,0,1,3,1,NOW(),NOW() FROM DUAL WHERE @tc_group IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='hlyboke-ochyshchennia');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Глибоке очищення','','Глибоке очищення — купити в Україні | Tiarecolor','Глибоке очищення: професійні товари для перукарів і колористів з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_group AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_group) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'hlyboke-ochyshchennia' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_item = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='hlyboke-ochyshchennia' AND query LIKE 'category_id=%' LIMIT 1));
-- Нейтралізація хімічних реакцій / Ліпідне відновлення
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_group,0,1,4,1,NOW(),NOW() FROM DUAL WHERE @tc_group IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='neitralizatsiia-khimichnykh-reaktsii');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Нейтралізація хімічних реакцій / Ліпідне відновлення','','Нейтралізація хімічних реакцій / Ліпідне відновлення — купити в Україні | Tiarecolor','Нейтралізація хімічних реакцій / Ліпідне відновлення: професійні товари для перукарів і колористів з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_group AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_group) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'neitralizatsiia-khimichnykh-reaktsii' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_item = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='neitralizatsiia-khimichnykh-reaktsii' AND query LIKE 'category_id=%' LIMIT 1));
-- Plex-системи
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_group,0,1,5,1,NOW(),NOW() FROM DUAL WHERE @tc_group IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='plex-systemy-dlia-maistriv');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Plex-системи','','Plex-системи — купити в Україні | Tiarecolor','Plex-системи: професійні товари для перукарів і колористів з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_group AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_group) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'plex-systemy-dlia-maistriv' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_item = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='plex-systemy-dlia-maistriv' AND query LIKE 'category_id=%' LIMIT 1));
-- Реконструкція волосся
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_group,0,1,6,1,NOW(),NOW() FROM DUAL WHERE @tc_group IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='rekonstruktsiia-volossia');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Реконструкція волосся','','Реконструкція волосся — купити в Україні | Tiarecolor','Реконструкція волосся: професійні товари для перукарів і колористів з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_group AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_group) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'rekonstruktsiia-volossia' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_item = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='rekonstruktsiia-volossia' AND query LIKE 'category_id=%' LIMIT 1));
-- Хімічна завивка
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_group,0,1,7,1,NOW(),NOW() FROM DUAL WHERE @tc_group IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='khimichna-zavyvka');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Хімічна завивка','','Хімічна завивка — купити в Україні | Tiarecolor','Хімічна завивка: професійні товари для перукарів і колористів з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_group AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_group) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'khimichna-zavyvka' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_item = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='khimichna-zavyvka' AND query LIKE 'category_id=%' LIMIT 1));
-- Інструменти для перукаря
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_root,0,1,2,1,NOW(),NOW() FROM DUAL WHERE @tc_root IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='instrumenty-dlia-perukaria');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Інструменти для перукаря','','Інструменти для перукаря — купити в Україні | Tiarecolor','Інструменти для перукаря: професійні товари для перукарів і колористів з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_root AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_root) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'instrumenty-dlia-perukaria' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_group = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='instrumenty-dlia-perukaria' AND query LIKE 'category_id=%' LIMIT 1));
-- Ножиці
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_group,0,1,1,1,NOW(),NOW() FROM DUAL WHERE @tc_group IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='nozhytsi');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Ножиці','','Ножиці — купити в Україні | Tiarecolor','Ножиці: професійні товари для перукарів і колористів з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_group AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_group) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'nozhytsi' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_item = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='nozhytsi' AND query LIKE 'category_id=%' LIMIT 1));
-- Філірувальні ножиці
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_group,0,1,2,1,NOW(),NOW() FROM DUAL WHERE @tc_group IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='filiruvalni-nozhytsi');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Філірувальні ножиці','','Філірувальні ножиці — купити в Україні | Tiarecolor','Філірувальні ножиці: професійні товари для перукарів і колористів з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_group AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_group) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'filiruvalni-nozhytsi' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_item = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='filiruvalni-nozhytsi' AND query LIKE 'category_id=%' LIMIT 1));
-- Затискачі
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_group,0,1,3,1,NOW(),NOW() FROM DUAL WHERE @tc_group IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='zatyskachi');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Затискачі','','Затискачі — купити в Україні | Tiarecolor','Затискачі: професійні товари для перукарів і колористів з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_group AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_group) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'zatyskachi' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_item = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='zatyskachi' AND query LIKE 'category_id=%' LIMIT 1));
-- Пульверизатори
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_group,0,1,4,1,NOW(),NOW() FROM DUAL WHERE @tc_group IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='pulveryzatory');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Пульверизатори','','Пульверизатори — купити в Україні | Tiarecolor','Пульверизатори: професійні товари для перукарів і колористів з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_group AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_group) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'pulveryzatory' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_item = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='pulveryzatory' AND query LIKE 'category_id=%' LIMIT 1));
-- Щітки-змітки
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_group,0,1,5,1,NOW(),NOW() FROM DUAL WHERE @tc_group IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='shchitky-zmitky');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Щітки-змітки','','Щітки-змітки — купити в Україні | Tiarecolor','Щітки-змітки: професійні товари для перукарів і колористів з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_group AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_group) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'shchitky-zmitky' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_item = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='shchitky-zmitky' AND query LIKE 'category_id=%' LIMIT 1));
-- Планшети для технік
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_group,0,1,6,1,NOW(),NOW() FROM DUAL WHERE @tc_group IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='planshety-dlia-tekhnik');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Планшети для технік','','Планшети для технік — купити в Україні | Tiarecolor','Планшети для технік: професійні товари для перукарів і колористів з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_group AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_group) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'planshety-dlia-tekhnik' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_item = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='planshety-dlia-tekhnik' AND query LIKE 'category_id=%' LIMIT 1));
-- Одяг для майстра
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_root,0,1,3,1,NOW(),NOW() FROM DUAL WHERE @tc_root IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='odiah-dlia-maistra');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Одяг для майстра','','Одяг для майстра — купити в Україні | Tiarecolor','Одяг для майстра: професійні товари для перукарів і колористів з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_root AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_root) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'odiah-dlia-maistra' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_group = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='odiah-dlia-maistra' AND query LIKE 'category_id=%' LIMIT 1));
-- Фартухи
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_group,0,1,1,1,NOW(),NOW() FROM DUAL WHERE @tc_group IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='fartukhy');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Фартухи','','Фартухи — купити в Україні | Tiarecolor','Фартухи: професійні товари для перукарів і колористів з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_group AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_group) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'fartukhy' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_item = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='fartukhy' AND query LIKE 'category_id=%' LIMIT 1));
-- Пеньюари
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_group,0,1,2,1,NOW(),NOW() FROM DUAL WHERE @tc_group IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='peniuary');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Пеньюари','','Пеньюари — купити в Україні | Tiarecolor','Пеньюари: професійні товари для перукарів і колористів з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_group AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_group) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'peniuary' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_item = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='peniuary' AND query LIKE 'category_id=%' LIMIT 1));
-- Халати
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_group,0,1,3,1,NOW(),NOW() FROM DUAL WHERE @tc_group IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='khalaty');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Халати','','Халати — купити в Україні | Tiarecolor','Халати: професійні товари для перукарів і колористів з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_group AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_group) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'khalaty' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_item = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='khalaty' AND query LIKE 'category_id=%' LIMIT 1));
-- Витратні матеріали
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_root,0,1,4,1,NOW(),NOW() FROM DUAL WHERE @tc_root IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='vytratni-materialy');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Витратні матеріали','','Витратні матеріали — купити в Україні | Tiarecolor','Витратні матеріали: професійні товари для перукарів і колористів з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_root AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_root) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'vytratni-materialy' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_group = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='vytratni-materialy' AND query LIKE 'category_id=%' LIMIT 1));
-- Мисочки
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_group,0,1,1,1,NOW(),NOW() FROM DUAL WHERE @tc_group IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='mysochky');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Мисочки','','Мисочки — купити в Україні | Tiarecolor','Мисочки: професійні товари для перукарів і колористів з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_group AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_group) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'mysochky' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_item = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='mysochky' AND query LIKE 'category_id=%' LIMIT 1));
-- Пензлики
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_group,0,1,2,1,NOW(),NOW() FROM DUAL WHERE @tc_group IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='penzlyky');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Пензлики','','Пензлики — купити в Україні | Tiarecolor','Пензлики: професійні товари для перукарів і колористів з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_group AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_group) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'penzlyky' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_item = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='penzlyky' AND query LIKE 'category_id=%' LIMIT 1));
-- Ваги
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_group,0,1,3,1,NOW(),NOW() FROM DUAL WHERE @tc_group IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='vahy');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Ваги','','Ваги — купити в Україні | Tiarecolor','Ваги: професійні товари для перукарів і колористів з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_group AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_group) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'vahy' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_item = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='vahy' AND query LIKE 'category_id=%' LIMIT 1));
-- Фольга
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_group,0,1,4,1,NOW(),NOW() FROM DUAL WHERE @tc_group IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='folha');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Фольга','','Фольга — купити в Україні | Tiarecolor','Фольга: професійні товари для перукарів і колористів з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_group AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_group) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'folha' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_item = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='folha' AND query LIKE 'category_id=%' LIMIT 1));
-- Рукавички
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_group,0,1,5,1,NOW(),NOW() FROM DUAL WHERE @tc_group IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='rukavychky');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Рукавички','','Рукавички — купити в Україні | Tiarecolor','Рукавички: професійні товари для перукарів і колористів з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_group AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_group) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'rukavychky' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_item = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='rukavychky' AND query LIKE 'category_id=%' LIMIT 1));
-- Комірці
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_group,0,1,6,1,NOW(),NOW() FROM DUAL WHERE @tc_group IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='komirtsi');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Комірці','','Комірці — купити в Україні | Tiarecolor','Комірці: професійні товари для перукарів і колористів з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_group AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_group) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'komirtsi' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_item = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='komirtsi' AND query LIKE 'category_id=%' LIMIT 1));
-- Одноразові рушники
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_group,0,1,7,1,NOW(),NOW() FROM DUAL WHERE @tc_group IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='odnorazovi-rushnyky');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Одноразові рушники','','Одноразові рушники — купити в Україні | Tiarecolor','Одноразові рушники: професійні товари для перукарів і колористів з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_group AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_group) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'odnorazovi-rushnyky' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_item = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='odnorazovi-rushnyky' AND query LIKE 'category_id=%' LIMIT 1));
-- Одноразові пеньюари
SET @tc_c = NULL;
INSERT INTO oc_category (image,parent_id,top,`column`,sort_order,status,date_added,date_modified) SELECT '',@tc_group,0,1,8,1,NOW(),NOW() FROM DUAL WHERE @tc_group IS NOT NULL AND NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='odnorazovi-peniuary');
SET @tc_c = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), NULL);
INSERT INTO oc_category_description (category_id,language_id,name,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT @tc_c,1,'Одноразові пеньюари','','Одноразові пеньюари — купити в Україні | Tiarecolor','Одноразові пеньюари: професійні товари для перукарів і колористів з доставкою по Україні. Спецціни для майстрів.','','' FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_to_store (category_id,store_id) SELECT @tc_c,0 FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,path_id,level FROM oc_category_path WHERE category_id=@tc_group AND @tc_c IS NOT NULL;
INSERT INTO oc_category_path (category_id,path_id,level) SELECT @tc_c,@tc_c,(SELECT COUNT(*) FROM oc_category_path WHERE category_id=@tc_group) FROM DUAL WHERE @tc_c IS NOT NULL;
INSERT INTO oc_seo_url (store_id,language_id,query,keyword) SELECT 0,1,CONCAT('category_id=',@tc_c),'odnorazovi-peniuary' FROM DUAL WHERE @tc_c IS NOT NULL;
SET @tc_item = COALESCE(@tc_c, (SELECT CAST(SUBSTRING(query,13) AS UNSIGNED) FROM oc_seo_url WHERE keyword='odnorazovi-peniuary' AND query LIKE 'category_id=%' LIMIT 1));

