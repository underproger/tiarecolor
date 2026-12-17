-- Tiarecolor: оновлення бази №11 (для сайту, де вже виконано install.sql і update-2…update-10).
-- 1) Реферальний кешбек майстра — лише за оплачені замовлення (вимикає «Автоматичну комісію» OpenCart, яка нараховувала вже на «Очікує оплати»,
--    і прибирає кешбек, нарахований за ще не оплачені замовлення). 2) У стандартній формі реєстрації лише роздрібна група:
--    ціни майстра відкриваються тільки підтвердженням заявки з документами. 3) Рекомендована ціна продажу товару (таблиця й поле у формі товару).
-- Налаштування теми, товари й замовлення не змінює (на балансі майстрів — лише виправлення кешбеку за неоплачені). Можна виконувати повторно. Префікс таблиць: oc_.
SET NAMES utf8mb4;
SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION';

-- 1. Реферальний кешбек: подія теми нараховує його, коли замовлення оплачене, і знімає, якщо скасоване
UPDATE oc_setting SET value = '0' WHERE store_id = 0 AND `key` = 'config_affiliate_auto';
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) SELECT 'tiarecolor','catalog/model/checkout/order/addOrderHistory/after','extension/tiarecolor/event/referral',1,0 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_event WHERE code = 'tiarecolor' AND action = 'extension/tiarecolor/event/referral');
-- кешбек, уже нарахований за неоплачені замовлення (статуси не з 2,3,5,15), — прибрати
DELETE ct FROM oc_customer_transaction ct JOIN oc_order o ON (o.order_id = ct.order_id AND o.affiliate_id = ct.customer_id) WHERE ct.order_id > 0 AND o.affiliate_id > 0 AND o.order_status_id NOT IN (2,3,5,15);
-- оплачені замовлення рефералів, за які кешбек ще не нараховано, — нарахувати
INSERT INTO oc_customer_transaction (customer_id, order_id, description, amount, date_added) SELECT o.affiliate_id, o.order_id, CONCAT('Реферальний кешбек за замовлення №', o.order_id), o.commission, NOW() FROM oc_order o JOIN oc_customer c ON (c.customer_id = o.affiliate_id) WHERE o.affiliate_id > 0 AND o.commission > 0 AND o.order_status_id IN (2,3,5,15) AND NOT EXISTS (SELECT 1 FROM oc_customer_transaction ct WHERE ct.order_id = o.order_id AND ct.customer_id = o.affiliate_id);

-- 2. Реєстрація: група «Майстер / салон» більше не вибирається у формі — лише через «Заявки майстрів»
SET @tc_retail = (SELECT value FROM oc_setting WHERE store_id = 0 AND `key` = 'config_customer_group_id' LIMIT 1);
UPDATE oc_setting SET value = CONCAT('["', COALESCE(@tc_retail, '1'), '"]'), serialized = 1 WHERE store_id = 0 AND `key` = 'config_customer_group_display';

-- 3. Модуль теми: таблиці й події адмінки (рекомендована ціна в товарі, «Товари в Excel» у меню «Каталог»)
-- модуль у Розширення → Модулі (встановлений), статус «Увімкнено»
DELETE FROM oc_extension WHERE type='module' AND code='tiarecolor';
INSERT INTO oc_extension (type,code) VALUES ('module','tiarecolor');
DELETE FROM oc_setting WHERE store_id=0 AND `key`='module_tiarecolor_status';
INSERT INTO oc_setting (store_id,code,`key`,value,serialized) VALUES (0,'module_tiarecolor','module_tiarecolor_status','1',0);
-- налаштування теми — окремий код, щоб «Видалити» модуль не стерло їх
UPDATE oc_setting SET code='tiarecolor_theme' WHERE store_id=0 AND `key`='module_tiarecolor_settings';
-- пункти меню адмінки: Дизайн → «Тема Tiarecolor», Покупці → «Заявки майстрів»
DELETE FROM oc_event WHERE code='tiarecolor_admin';
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor_admin','admin/view/common/column_left/before','extension/module/tiarecolor/menu',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor_admin','admin/view/catalog/information_form/after','extension/module/tiarecolor/infonotice',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor_admin','admin/view/blog/*/after','extension/module/tiarecolor/blognotice',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor_admin','admin/model/blog/article/addArticle/after','extension/module/tiarecolor/blogsave',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor_admin','admin/model/blog/article/editArticle/after','extension/module/tiarecolor/blogsave',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor_admin','admin/model/blog/article/deleteArticle/after','extension/module/tiarecolor/blogsave',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor_admin','admin/view/mail/*/after','extension/tiarecolor/mail/view',1,0);
-- товар: «Рекомендована ціна продажу» (для майстрів) у вкладці «Дані»
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor_admin','admin/view/catalog/product_form/after','extension/module/tiarecolor/productform',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor_admin','admin/model/catalog/product/addProduct/after','extension/module/tiarecolor/productsave',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor_admin','admin/model/catalog/product/editProduct/after','extension/module/tiarecolor/productsave',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor_admin','admin/model/catalog/product/deleteProduct/after','extension/module/tiarecolor/productsave',1,0);
-- заявки майстрів; вміст інформаційних сторінок (поля замість HTML)
CREATE TABLE IF NOT EXISTS `oc_tiarecolor_verify` (`customer_id` int(11) NOT NULL, `status` varchar(16) NOT NULL DEFAULT 'wait', `data` mediumtext NOT NULL, `reason` text NOT NULL, `date_added` datetime NOT NULL, `date_modified` datetime NOT NULL, PRIMARY KEY (`customer_id`), KEY `status` (`status`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `oc_tiarecolor_page` (`page_key` varchar(32) NOT NULL, `data` mediumtext NOT NULL, `date_modified` datetime NOT NULL, PRIMARY KEY (`page_key`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `oc_tiarecolor_article` (`article_id` int(11) NOT NULL, `language_id` int(11) NOT NULL, `lead` text NOT NULL, `tags` varchar(500) NOT NULL DEFAULT '', `cta_text` varchar(255) NOT NULL DEFAULT '', `cta_link` varchar(500) NOT NULL DEFAULT '', PRIMARY KEY (`article_id`,`language_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `oc_tiarecolor_product` (`product_id` int(11) NOT NULL, `rrp` decimal(15,4) NOT NULL DEFAULT '0.0000', PRIMARY KEY (`product_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
-- стандартні листи OpenCart — через обгортку теми: збій пошти не зриває оформлення замовлення
UPDATE oc_event SET action='extension/tiarecolor/mailsafe/order' WHERE code='mail_order_add' AND action='mail/order';
UPDATE oc_event SET action='extension/tiarecolor/mailsafe/orderalert' WHERE code='mail_order_alert' AND action='mail/order/alert';
UPDATE oc_event SET action='extension/tiarecolor/mailsafe/register' WHERE code='mail_customer_add' AND action='mail/register';
UPDATE oc_event SET action='extension/tiarecolor/mailsafe/registeralert' WHERE code='mail_customer_alert' AND action='mail/register/alert';
UPDATE oc_event SET action='extension/tiarecolor/mailsafe/forgotten' WHERE code='mail_forgotten' AND action='mail/forgotten';
UPDATE oc_event SET action='extension/tiarecolor/mailsafe/transaction' WHERE code='mail_transaction' AND action='mail/transaction';
UPDATE oc_event SET action='extension/tiarecolor/mailsafe/affiliate' WHERE code='mail_affiliate_add' AND action='mail/affiliate';
UPDATE oc_event SET action='extension/tiarecolor/mailsafe/affiliatealert' WHERE code='mail_affiliate_alert' AND action='mail/affiliate/alert';
-- накопичувальна знижка: Розширення → Підсумки замовлення (встановлюється один раз; статус і порядок потім змінюються в адмінці)
INSERT INTO oc_extension (type,code) SELECT 'total','tiarecolor_level' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_extension WHERE type='total' AND code='tiarecolor_level');
INSERT INTO oc_setting (store_id,code,`key`,value,serialized) SELECT 0,'total_tiarecolor_level','total_tiarecolor_level_status','1',0 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_setting WHERE store_id=0 AND `key`='total_tiarecolor_level_status');
INSERT INTO oc_setting (store_id,code,`key`,value,serialized) SELECT 0,'total_tiarecolor_level','total_tiarecolor_level_sort_order','2',0 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_setting WHERE store_id=0 AND `key`='total_tiarecolor_level_sort_order');
-- права групи «Адміністратор» на модуль і розширення знижки
UPDATE oc_user_group SET permission = REPLACE(permission, '"access":[', '"access":["extension/module/tiarecolor",') WHERE user_group_id = 1 AND permission NOT LIKE '%"access":[%"extension/module/tiarecolor"%"modify":[%';
UPDATE oc_user_group SET permission = REPLACE(permission, '"modify":[', '"modify":["extension/module/tiarecolor",') WHERE user_group_id = 1 AND permission NOT LIKE '%"modify":[%"extension/module/tiarecolor"%';
UPDATE oc_user_group SET permission = REPLACE(permission, '"access":[', '"access":["extension/total/tiarecolor_level",') WHERE user_group_id = 1 AND permission NOT LIKE '%"access":[%"extension/total/tiarecolor_level"%"modify":[%';
UPDATE oc_user_group SET permission = REPLACE(permission, '"modify":[', '"modify":["extension/total/tiarecolor_level",') WHERE user_group_id = 1 AND permission NOT LIKE '%"modify":[%"extension/total/tiarecolor_level"%';
