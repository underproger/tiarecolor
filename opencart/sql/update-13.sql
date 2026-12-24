-- Tiarecolor: оновлення бази №13 (для сайту, де вже виконано install.sql і update-2…update-11).
-- Об'єми товару, відео, підписка, відгуки лише покупців, tiare bonus за галочкою, нові способи оплати, сервісні сторінки, пошук.
-- Товари, замовлення, покупців і тексти, змінені в адмінці, не чіпає. Можна виконувати повторно. Префікс таблиць: oc_.
-- Порядок: спершу файли, потім цей SQL, потім Розширення → Модифікатори → «Оновити» і очищення кешу теми.
SET NAMES utf8mb4;
SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION';

-- 0. Модуль теми в адмінці: таблиці й події (поля товару, відео, реферали, підписники)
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
-- великі форми (товар зі 100+ відтінками, опція «Відтінок»): усі поля одним рядком, інакше PHP відкидає понад max_input_vars
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor_admin','admin/view/common/header/before','extension/module/tiarecolor/adminhead',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor_admin','admin/controller/*/before','extension/module/tiarecolor/unpack',1,0);
-- товар: поля теми — вкладки «Склад INCI», «Спосіб застосування»…, група об'ємів, рекомендована ціна продажу
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor_admin','admin/view/catalog/product_form/before','extension/module/tiarecolor/productformbefore',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor_admin','admin/view/catalog/product_form/after','extension/module/tiarecolor/productform',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor_admin','admin/model/catalog/product/addProduct/after','extension/module/tiarecolor/productsave',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor_admin','admin/model/catalog/product/editProduct/after','extension/module/tiarecolor/productsave',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor_admin','admin/model/catalog/product/deleteProduct/after','extension/module/tiarecolor/productsave',1,0);
-- заявки майстрів; вміст інформаційних сторінок (поля замість HTML)
CREATE TABLE IF NOT EXISTS `oc_tiarecolor_verify` (`customer_id` int(11) NOT NULL, `status` varchar(16) NOT NULL DEFAULT 'wait', `data` mediumtext NOT NULL, `reason` text NOT NULL, `date_added` datetime NOT NULL, `date_modified` datetime NOT NULL, PRIMARY KEY (`customer_id`), KEY `status` (`status`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `oc_tiarecolor_page` (`page_key` varchar(32) NOT NULL, `data` mediumtext NOT NULL, `date_modified` datetime NOT NULL, PRIMARY KEY (`page_key`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `oc_tiarecolor_article` (`article_id` int(11) NOT NULL, `language_id` int(11) NOT NULL, `lead` text NOT NULL, `tags` varchar(500) NOT NULL DEFAULT '', `cta_text` varchar(255) NOT NULL DEFAULT '', `cta_link` varchar(500) NOT NULL DEFAULT '', PRIMARY KEY (`article_id`,`language_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `oc_tiarecolor_product` (`product_id` int(11) NOT NULL, `rrp` decimal(15,4) NOT NULL DEFAULT '0.0000', `variant` varchar(64) NOT NULL DEFAULT '', PRIMARY KEY (`product_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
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

-- 1. Таблиці: група об'ємів товару, відео, підписники розсилки, захист форм від перебору
SET @tc_has = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'oc_tiarecolor_product' AND COLUMN_NAME = 'variant');
SET @tc_sql = IF(@tc_has = 0, 'ALTER TABLE `oc_tiarecolor_product` ADD COLUMN `variant` varchar(64) NOT NULL DEFAULT ''''', 'DO 0');
PREPARE tc_stmt FROM @tc_sql;
EXECUTE tc_stmt;
DEALLOCATE PREPARE tc_stmt;
SET @tc_has = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'oc_tiarecolor_product' AND COLUMN_NAME = 'price_calc');
SET @tc_sql = IF(@tc_has = 0, 'ALTER TABLE `oc_tiarecolor_product` ADD COLUMN `price_calc` decimal(15,4) NOT NULL DEFAULT ''0.0000'', ADD COLUMN `master_calc` decimal(15,4) NOT NULL DEFAULT ''0.0000''', 'DO 0');
PREPARE tc_stmt FROM @tc_sql;
EXECUTE tc_stmt;
DEALLOCATE PREPARE tc_stmt;
CREATE TABLE IF NOT EXISTS `oc_tiarecolor_unit` (`unit_id` int(11) NOT NULL AUTO_INCREMENT, `product_id` int(11) NOT NULL, `option_value_id` int(11) NOT NULL DEFAULT '0', `ean` varchar(32) NOT NULL DEFAULT '', `purchase` decimal(15,4) NOT NULL DEFAULT '0.0000', `photo` varchar(255) NOT NULL DEFAULT '', `image` varchar(255) NOT NULL DEFAULT '', PRIMARY KEY (`unit_id`), UNIQUE KEY `unit` (`product_id`,`option_value_id`), KEY `ean` (`ean`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `oc_tiarecolor_video` (`video_id` int(11) NOT NULL AUTO_INCREMENT, `type` varchar(16) NOT NULL DEFAULT 'learn', `title` varchar(255) NOT NULL, `author` varchar(160) NOT NULL DEFAULT '', `text` text NOT NULL, `link` varchar(500) NOT NULL DEFAULT '', `file` varchar(255) NOT NULL DEFAULT '', `poster` varchar(255) NOT NULL DEFAULT '', `duration` int(11) NOT NULL DEFAULT '0', `sort_order` int(11) NOT NULL DEFAULT '0', `status` tinyint(1) NOT NULL DEFAULT '1', `date_added` datetime NOT NULL, PRIMARY KEY (`video_id`), KEY `type` (`type`,`status`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `oc_tiarecolor_subscriber` (`subscriber_id` int(11) NOT NULL AUTO_INCREMENT, `email` varchar(96) NOT NULL, `status` tinyint(1) NOT NULL DEFAULT '1', `ip` varchar(45) NOT NULL DEFAULT '', `date_added` datetime NOT NULL, PRIMARY KEY (`subscriber_id`), UNIQUE KEY `email` (`email`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `oc_tiarecolor_guard` (`guard_id` int(11) NOT NULL AUTO_INCREMENT, `kind` varchar(16) NOT NULL, `ip` varchar(45) NOT NULL, `date_added` datetime NOT NULL, PRIMARY KEY (`guard_id`), KEY `kind_ip` (`kind`,`ip`,`date_added`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
-- 2. Події теми: відгуки лише покупців, пошук з виправленням, tiare bonus за галочкою, сервісні сторінки в оформленні сайту
DELETE FROM oc_event WHERE code='tiarecolor' AND action IN ('extension/tiarecolor/event/coins','extension/tiarecolor/event/langbank');
DELETE FROM oc_event WHERE code='tiarecolor' AND `trigger`='catalog/view/account/reward/before';
DELETE FROM oc_event WHERE code='tiarecolor' AND `trigger`='catalog/controller/product/product/write/before';
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/controller/product/product/write/before','extension/tiarecolor/event/reviewwrite',1,0);
DELETE FROM oc_event WHERE code='tiarecolor' AND `trigger`='catalog/controller/checkout/cart/add/before';
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/controller/checkout/cart/add/before','extension/tiarecolor/event/cartadd',1,0);
DELETE FROM oc_event WHERE code='tiarecolor' AND `trigger`='catalog/controller/product/search/before';
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/controller/product/search/before','extension/tiarecolor/event/searchbefore',1,0);
DELETE FROM oc_event WHERE code='tiarecolor' AND `trigger`='catalog/model/extension/total/credit/getTotal/before';
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/model/extension/total/credit/getTotal/before','extension/tiarecolor/event/bonustotal',1,0);
DELETE FROM oc_event WHERE code='tiarecolor' AND `trigger`='catalog/language/extension/payment/bank_transfer/after';
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/language/extension/payment/bank_transfer/after','extension/tiarecolor/event/langfix',1,0);
DELETE FROM oc_event WHERE code='tiarecolor' AND `trigger`='catalog/language/extension/payment/free_checkout/after';
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/language/extension/payment/free_checkout/after','extension/tiarecolor/event/langfix',1,0);
DELETE FROM oc_event WHERE code='tiarecolor' AND `trigger`='catalog/language/extension/total/credit/after';
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/language/extension/total/credit/after','extension/tiarecolor/event/langfix',1,0);
DELETE FROM oc_event WHERE code='tiarecolor' AND `trigger`='catalog/language/extension/total/coupon/after';
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/language/extension/total/coupon/after','extension/tiarecolor/event/langfix',1,0);
DELETE FROM oc_event WHERE code='tiarecolor' AND `trigger`='catalog/language/product/product/after';
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/language/product/product/after','extension/tiarecolor/event/langfix',1,0);
DELETE FROM oc_event WHERE code='tiarecolor' AND `trigger`='catalog/language/product/manufacturer/after';
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/language/product/manufacturer/after','extension/tiarecolor/event/langfix',1,0);
DELETE FROM oc_event WHERE code='tiarecolor' AND `trigger`='catalog/language/account/return/after';
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/language/account/return/after','extension/tiarecolor/event/langfix',1,0);
DELETE FROM oc_event WHERE code='tiarecolor' AND `trigger`='catalog/language/extension/module/ocfilter/after';
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/language/extension/module/ocfilter/after','extension/tiarecolor/event/langfix',1,0);
DELETE FROM oc_event WHERE code='tiarecolor' AND `trigger`='catalog/controller/affiliate/*/before';
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/controller/affiliate/*/before','extension/tiarecolor/event/closed',1,0);
DELETE FROM oc_event WHERE code='tiarecolor' AND `trigger`='catalog/controller/account/affiliate*/before';
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/controller/account/affiliate*/before','extension/tiarecolor/event/closed',1,0);
DELETE FROM oc_event WHERE code='tiarecolor' AND `trigger`='catalog/controller/account/tracking*/before';
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/controller/account/tracking*/before','extension/tiarecolor/event/closed',1,0);
DELETE FROM oc_event WHERE code='tiarecolor' AND `trigger`='catalog/controller/account/reward*/before';
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/controller/account/reward*/before','extension/tiarecolor/event/closed',1,0);
DELETE FROM oc_event WHERE code='tiarecolor' AND `trigger`='catalog/controller/account/download*/before';
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/controller/account/download*/before','extension/tiarecolor/event/closed',1,0);
DELETE FROM oc_event WHERE code='tiarecolor' AND `trigger`='catalog/controller/account/recurring*/before';
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/controller/account/recurring*/before','extension/tiarecolor/event/closed',1,0);
DELETE FROM oc_event WHERE code='tiarecolor' AND `trigger`='catalog/controller/account/newsletter*/before';
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/controller/account/newsletter*/before','extension/tiarecolor/event/closed',1,0);
DELETE FROM oc_event WHERE code='tiarecolor' AND `trigger`='catalog/controller/product/compare*/before';
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/controller/product/compare*/before','extension/tiarecolor/event/closed',1,0);
DELETE FROM oc_event WHERE code='tiarecolor' AND `trigger`='catalog/view/product/manufacturer_list/before';
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/product/manufacturer_list/before','extension/tiarecolor/event/brandlist',1,0);
DELETE FROM oc_event WHERE code='tiarecolor' AND `trigger`='catalog/view/information/sitemap/before';
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/information/sitemap/before','extension/tiarecolor/event/sitemap',1,0);
DELETE FROM oc_event WHERE code='tiarecolor' AND `trigger`='catalog/view/account/return_form/before';
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/account/return_form/before','extension/tiarecolor/event/returnform',1,0);
DELETE FROM oc_event WHERE code='tiarecolor' AND `trigger`='catalog/view/account/return_list/before';
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/account/return_list/before','extension/tiarecolor/event/account',1,0);
DELETE FROM oc_event WHERE code='tiarecolor' AND `trigger`='catalog/view/account/return_info/before';
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/account/return_info/before','extension/tiarecolor/event/account',1,0);
-- 3. Оплата: «Картка онлайн, Apple Pay, Google Pay» (поки без еквайрингу — посилання надсилає менеджер) і «За реквізитами ФОП»
INSERT INTO oc_extension (type,code) SELECT 'payment','tiarecolor_card' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_extension WHERE type='payment' AND code='tiarecolor_card');
INSERT INTO oc_setting (store_id,code,`key`,value,serialized) SELECT 0,'payment_tiarecolor_card','payment_tiarecolor_card_status','1',0 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_setting WHERE store_id=0 AND `key`='payment_tiarecolor_card_status');
INSERT INTO oc_setting (store_id,code,`key`,value,serialized) SELECT 0,'payment_tiarecolor_card','payment_tiarecolor_card_sort_order','1',0 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_setting WHERE store_id=0 AND `key`='payment_tiarecolor_card_sort_order');
INSERT INTO oc_setting (store_id,code,`key`,value,serialized) SELECT 0,'payment_tiarecolor_card','payment_tiarecolor_card_order_status_id','1',0 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_setting WHERE store_id=0 AND `key`='payment_tiarecolor_card_order_status_id');
INSERT INTO oc_setting (store_id,code,`key`,value,serialized) SELECT 0,'payment_tiarecolor_card','payment_tiarecolor_card_text','Після підтвердження замовлення менеджер надішле посилання для оплати карткою Visa / Mastercard, Apple Pay або Google Pay. Замовлення відправимо після надходження оплати.',0 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_setting WHERE store_id=0 AND `key`='payment_tiarecolor_card_text');
UPDATE oc_setting SET value='Реквізити ФОП для оплати менеджер надішле після підтвердження замовлення. Замовлення відправимо після надходження оплати.' WHERE store_id=0 AND `key`='payment_bank_transfer_bank1' AND value='Після підтвердження замовлення менеджер надішле посилання для оплати карткою Visa / Mastercard, Apple Pay або Google Pay. Замовлення відправимо після надходження оплати.';
UPDATE oc_setting SET value='2' WHERE store_id=0 AND `key`='payment_bank_transfer_sort_order' AND value='1';
INSERT INTO oc_extension (type,code) SELECT 'payment','free_checkout' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_extension WHERE type='payment' AND code='free_checkout');
INSERT INTO oc_setting (store_id,code,`key`,value,serialized) SELECT 0,'payment_free_checkout','payment_free_checkout_status','1',0 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_setting WHERE store_id=0 AND `key`='payment_free_checkout_status');
INSERT INTO oc_setting (store_id,code,`key`,value,serialized) SELECT 0,'payment_free_checkout','payment_free_checkout_order_status_id','2',0 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_setting WHERE store_id=0 AND `key`='payment_free_checkout_order_status_id');
-- замовлення, повністю оплачене бонусами або сертифікатом, — одразу «В обробці»
UPDATE oc_setting SET value='2' WHERE store_id=0 AND `key`='payment_free_checkout_order_status_id' AND value='1';
UPDATE oc_user_group SET permission = REPLACE(permission, '"access":[', '"access":["extension/payment/tiarecolor_card",') WHERE user_group_id = 1 AND permission NOT LIKE '%"access":[%"extension/payment/tiarecolor_card"%"modify":[%';
UPDATE oc_user_group SET permission = REPLACE(permission, '"modify":[', '"modify":["extension/payment/tiarecolor_card",') WHERE user_group_id = 1 AND permission NOT LIKE '%"modify":[%"extension/payment/tiarecolor_card"%';
-- 4. Відгуки пишуть лише покупці; балів за покупки немає (знижка + реферальні tiare bonus)
UPDATE oc_setting SET value='0' WHERE store_id=0 AND `key`='config_review_guest';
UPDATE oc_setting SET value='0' WHERE store_id=0 AND `key`='total_reward_status';
DELETE FROM oc_product_reward;
DELETE FROM oc_seo_url WHERE query='account/reward';
-- 5. Тексти (лише ті, що лишились зі зразка)
UPDATE oc_attribute_description SET name='Склад INCI' WHERE language_id=1 AND name='Склад';
UPDATE oc_customer_group_description SET description='Роздрібні ціни й накопичувальна знижка, яка росте з кожним оплаченим замовленням.' WHERE language_id=1 AND customer_group_id=1 AND description LIKE '%beauty coins%';
UPDATE oc_information_description SET title='Система лояльності' WHERE language_id=1 AND title='Програма лояльності';
UPDATE oc_information_description SET meta_title='Система лояльності | Tiarecolor' WHERE language_id=1 AND meta_title='Програма лояльності | Tiarecolor';
UPDATE oc_information_description SET meta_description='Система лояльності tiarecolor.ua: накопичувальна знижка на кожне наступне замовлення і реферальна програма з кешбеком tiare bonus.' WHERE language_id=1 AND meta_description LIKE '%beauty coins%';
UPDATE oc_information_description SET meta_description=REPLACE(REPLACE(meta_description,'2 000 грн','5 000 грн'),'2000 грн','5 000 грн') WHERE language_id=1 AND information_id=2;
UPDATE oc_return_reason SET name='Товар пошкоджено або зламано' WHERE language_id=1 AND return_reason_id=1 AND name LIKE 'Отримано/доставлено несправним%';
UPDATE oc_return_reason SET name='Отримано не той товар' WHERE language_id=1 AND return_reason_id=2 AND name LIKE 'Отримано не той%';
UPDATE oc_return_reason SET name='Помилка в замовленні' WHERE language_id=1 AND return_reason_id=3 AND name='Помилкове замовлення';
UPDATE oc_return_reason SET name='Брак товару (опишіть у коментарі)' WHERE language_id=1 AND return_reason_id=4 AND name LIKE 'Несправний%';
UPDATE oc_return_reason SET name='Інша причина (вкажіть у коментарі)' WHERE language_id=1 AND return_reason_id=5 AND name LIKE 'Інше (інша причина)%';
-- фільтри каталогу: довгі списки (лінійки, бренди) — перші 8 значень і «Показати ще»
SET @tc_ocf = (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'oc_ocfilter_setting');
SET @tc_sql = IF(@tc_ocf > 0, 'UPDATE `oc_ocfilter_setting` SET `value` = ''8'' WHERE `key` = ''show_values_limit'' AND `value` = ''0''', 'DO 0');
PREPARE tc_stmt FROM @tc_sql;
EXECUTE tc_stmt;
DEALLOCATE PREPARE tc_stmt;
-- 6. Товар-зразок «крем-фарба»: фото одного відтінку прибрано з галереї — тепер туди підставляється фото обраного відтінку
DELETE FROM oc_product_image WHERE image='catalog/tiarecolor/product/fanola-110-3.webp';
-- 7. Адреси нових сторінок
DELETE FROM oc_seo_url WHERE query='extension/tiarecolor/videos/learn';
INSERT INTO oc_seo_url (store_id, language_id, query, keyword) SELECT 0,1,'extension/tiarecolor/videos/learn','navchalni-video' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='navchalni-video');
DELETE FROM oc_seo_url WHERE query='extension/tiarecolor/videos/reviews';
INSERT INTO oc_seo_url (store_id, language_id, query, keyword) SELECT 0,1,'extension/tiarecolor/videos/reviews','video-vidhuky-maistriv' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='video-vidhuky-maistriv');
DELETE FROM oc_seo_url WHERE query='information/sitemap';
INSERT INTO oc_seo_url (store_id, language_id, query, keyword) SELECT 0,1,'information/sitemap','karta-saitu' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='karta-saitu');
DELETE FROM oc_seo_url WHERE query='account/return/add';
INSERT INTO oc_seo_url (store_id, language_id, query, keyword) SELECT 0,1,'account/return/add','zaiavka-na-povernennia' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_seo_url WHERE keyword='zaiavka-na-povernennia');
-- 8. Приклади відео (лише якщо відео ще немає): видаліть або замініть у Каталог → «Відео»
SET @tc_videos = (SELECT COUNT(*) FROM oc_tiarecolor_video);
INSERT INTO oc_tiarecolor_video (type,title,author,`text`,link,`file`,poster,duration,sort_order,status,date_added) SELECT 'learn','Приклад: навчальне відео','','Замініть своїм уроком у розділі Каталог → Відео: файл mp4 або посилання на YouTube.','','catalog/tiarecolor/video/pryklad-urok-1.mp4','catalog/tiarecolor/video/pryklad-urok-1.jpg',6,1,1,NOW() FROM DUAL WHERE @tc_videos = 0;
INSERT INTO oc_tiarecolor_video (type,title,author,`text`,link,`file`,poster,duration,sort_order,status,date_added) SELECT 'learn','Приклад: ще один урок','','Останні три відео показуються тут, решта — на сторінці «Навчальні відео».','','catalog/tiarecolor/video/pryklad-urok-2.mp4','catalog/tiarecolor/video/pryklad-urok-2.jpg',6,2,1,NOW() FROM DUAL WHERE @tc_videos = 0;
INSERT INTO oc_tiarecolor_video (type,title,author,`text`,link,`file`,poster,duration,sort_order,status,date_added) SELECT 'review','Приклад: відео-відгук майстра','Ім’я майстра, місто','','','catalog/tiarecolor/video/pryklad-vidhuk.mp4','catalog/tiarecolor/video/pryklad-vidhuk.jpg',6,1,1,NOW() FROM DUAL WHERE @tc_videos = 0;
