-- Tiarecolor: оновлення бази №6 (для сайту, де вже виконано install.sql і update-2…update-5).
-- Накопичувальна знижка: встановлює розширення «Tiarecolor — накопичувальна знижка» (Розширення → Підсумки замовлення)
-- і дає групі «Адміністратор» права на нього. Налаштування теми, товари, покупців і замовлення не змінює.
-- Можна виконувати повторно. Префікс таблиць: oc_.
SET NAMES utf8mb4;
SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION';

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
