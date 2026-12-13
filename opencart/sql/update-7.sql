-- Tiarecolor: оновлення бази №7 (для сайту, де вже виконано install.sql і update-2…update-6).
-- Листи в оформленні сайту: події теми для вітрини (catalog/view/mail/*/after) і адмінки (admin/view/mail/*/after).
-- Після SQL обов’язково: Розширення → Модифікатори → «Оновити» (модифікатор Tiarecolor 1.1 вмикає HTML для текстових листів OpenCart).
-- Налаштування теми, статті, товари, покупців і замовлення не змінює. Можна виконувати повторно. Префікс таблиць: oc_.
SET NAMES utf8mb4;
SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION';

DELETE FROM oc_event WHERE code='tiarecolor';
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/common/header/before','extension/tiarecolor/event/header',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/common/footer/before','extension/tiarecolor/event/footer',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/common/cart/before','extension/tiarecolor/event/cart',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/common/home/before','extension/tiarecolor/event/home',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/product/category/before','extension/tiarecolor/event/listing',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/product/search/before','extension/tiarecolor/event/listing',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/product/special/before','extension/tiarecolor/event/listing',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/product/manufacturer_info/before','extension/tiarecolor/event/listing',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/extension/tiarecolor/listing/before','extension/tiarecolor/event/listing',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/product/product/before','extension/tiarecolor/event/product',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/product/review/before','extension/tiarecolor/event/review',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/information/information/before','extension/tiarecolor/event/information',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/checkout/cart/before','extension/tiarecolor/event/cartpage',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/extension/tiarecolor/checkout/before','extension/tiarecolor/event/checkoutpage',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/common/success/before','extension/tiarecolor/event/success',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/controller/checkout/checkout/before','extension/tiarecolor/event/checkoutredirect',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/language/extension/payment/bank_transfer/after','extension/tiarecolor/event/langbank',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/account/account/before','extension/tiarecolor/event/account',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/account/order_list/before','extension/tiarecolor/event/account',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/account/order_info/before','extension/tiarecolor/event/account',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/account/edit/before','extension/tiarecolor/event/account',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/account/address_list/before','extension/tiarecolor/event/account',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/account/wishlist/before','extension/tiarecolor/event/account',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/account/reward/before','extension/tiarecolor/event/account',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/account/transaction/before','extension/tiarecolor/event/account',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/account/login/before','extension/tiarecolor/event/account',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/account/register/before','extension/tiarecolor/event/account',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/account/forgotten/before','extension/tiarecolor/event/account',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/account/reset/before','extension/tiarecolor/event/account',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/extension/tiarecolor/verify/before','extension/tiarecolor/event/account',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/extension/tiarecolor/referrals/before','extension/tiarecolor/event/account',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/controller/account/password/before','extension/tiarecolor/event/accredirect',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/controller/account/address/add/before','extension/tiarecolor/event/accredirect',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/controller/account/address/edit/before','extension/tiarecolor/event/accredirect',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/information/contact/before','extension/tiarecolor/event/contact',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/language/information/contact/after','extension/tiarecolor/event/langcontact',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/error/not_found/before','extension/tiarecolor/event/notfound',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/controller/product/category/before','extension/tiarecolor/event/noindexfix',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/controller/product/special/before','extension/tiarecolor/event/noindexfix',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/controller/product/manufacturer/info/before','extension/tiarecolor/event/noindexfix',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/controller/blog/category/before','extension/tiarecolor/event/noindexfix',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/controller/blog/latest/before','extension/tiarecolor/event/noindexfix',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/controller/checkout/success/before','extension/tiarecolor/event/successbefore',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/model/checkout/order/addOrderHistory/after','extension/tiarecolor/event/coins',1,0);
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor','catalog/view/mail/*/after','extension/tiarecolor/mail/view',1,0);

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
INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('tiarecolor_admin','admin/view/mail/*/after','extension/tiarecolor/mail/view',1,0);
-- заявки майстрів; вміст інформаційних сторінок (поля замість HTML)
CREATE TABLE IF NOT EXISTS `oc_tiarecolor_verify` (`customer_id` int(11) NOT NULL, `status` varchar(16) NOT NULL DEFAULT 'wait', `data` mediumtext NOT NULL, `reason` text NOT NULL, `date_added` datetime NOT NULL, `date_modified` datetime NOT NULL, PRIMARY KEY (`customer_id`), KEY `status` (`status`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `oc_tiarecolor_page` (`page_key` varchar(32) NOT NULL, `data` mediumtext NOT NULL, `date_modified` datetime NOT NULL, PRIMARY KEY (`page_key`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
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
