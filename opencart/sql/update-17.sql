-- Оновлення 17 (28.12.2026): онлайн-оплата mono / LiqPay і «Нова Пошта» (списки міст та відділень, накладні зі сторінки замовлення).
-- Ключі вписуються в адмінці: Система → Онлайн-оплата і Система → Нова Пошта. Без ключів сайт працює, як раніше: посилання на оплату надсилає менеджер.
CREATE TABLE IF NOT EXISTS `oc_tiarecolor_payment` (
  `payment_id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `service` varchar(16) NOT NULL DEFAULT '',
  `invoice_id` varchar(64) NOT NULL DEFAULT '',
  `page_url` varchar(255) NOT NULL DEFAULT '',
  `amount` int(11) NOT NULL DEFAULT '0',
  `status` varchar(16) NOT NULL DEFAULT 'new',
  `state` varchar(32) NOT NULL DEFAULT '',
  `paid` int(11) NOT NULL DEFAULT '0',
  `refunded` int(11) NOT NULL DEFAULT '0',
  `method` varchar(64) NOT NULL DEFAULT '',
  `error` varchar(255) NOT NULL DEFAULT '',
  `test` tinyint(1) NOT NULL DEFAULT '0',
  `date_added` datetime NOT NULL,
  `date_modified` datetime NOT NULL,
  `date_checked` datetime DEFAULT NULL,
  `date_paid` datetime DEFAULT NULL,
  PRIMARY KEY (`payment_id`),
  KEY `order_id` (`order_id`),
  KEY `invoice` (`service`,`invoice_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `oc_tiarecolor_delivery` (
  `order_id` int(11) NOT NULL,
  `kind` varchar(16) NOT NULL DEFAULT '',
  `city_ref` varchar(36) NOT NULL DEFAULT '',
  `settlement_ref` varchar(36) NOT NULL DEFAULT '',
  `point_ref` varchar(36) NOT NULL DEFAULT '',
  `street` varchar(120) NOT NULL DEFAULT '',
  `house` varchar(20) NOT NULL DEFAULT '',
  `flat` varchar(20) NOT NULL DEFAULT '',
  `label` varchar(255) NOT NULL DEFAULT '',
  `weight` decimal(8,2) NOT NULL DEFAULT '0.00',
  `doc_number` varchar(20) NOT NULL DEFAULT '',
  `doc_ref` varchar(36) NOT NULL DEFAULT '',
  `doc_cost` decimal(10,2) NOT NULL DEFAULT '0.00',
  `doc_date` varchar(20) NOT NULL DEFAULT '',
  `date_modified` datetime NOT NULL,
  PRIMARY KEY (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- панелі «Оплата карткою» й «Нова Пошта» на сторінці замовлення в адмінці
DELETE FROM `oc_event` WHERE `action` = 'extension/tiarecolor/order/panel';
INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`) VALUES ('tiarecolor_admin', 'admin/view/sale/order_info/after', 'extension/tiarecolor/order/panel', 1, 0);

-- статуси: після оплати — «В обробці», після повернення грошей — «Повернено кошти», після накладної — «Відправлено»
INSERT INTO `oc_setting` (`store_id`, `code`, `key`, `value`, `serialized`) SELECT 0, 'payment_tiarecolor_card', 'payment_tiarecolor_card_paid_status_id', '2', 0 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `oc_setting` WHERE `store_id` = 0 AND `key` = 'payment_tiarecolor_card_paid_status_id');
INSERT INTO `oc_setting` (`store_id`, `code`, `key`, `value`, `serialized`) SELECT 0, 'payment_tiarecolor_card', 'payment_tiarecolor_card_refund_status_id', '11', 0 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `oc_setting` WHERE `store_id` = 0 AND `key` = 'payment_tiarecolor_card_refund_status_id');
INSERT INTO `oc_setting` (`store_id`, `code`, `key`, `value`, `serialized`) SELECT 0, 'shipping_tiarecolor_np', 'shipping_tiarecolor_np_sent_status_id', '3', 0 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `oc_setting` WHERE `store_id` = 0 AND `key` = 'shipping_tiarecolor_np_sent_status_id');
