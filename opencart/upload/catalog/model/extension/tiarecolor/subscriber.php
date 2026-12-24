<?php
/**
 * Tiarecolor — підписники розсилки (форма в підвалі). Список і вивантаження — в адмінці: Маркетинг → «Підписники розсилки».
 * Якщо адреса належить зареєстрованому покупцю, ставиться і стандартна позначка OpenCart «Розсилка».
 */
class ModelExtensionTiarecolorSubscriber extends Model {
	public function add($email, $ip = '') {
		$email = utf8_strtolower(trim($email));

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "tiarecolor_subscriber` (`subscriber_id` int(11) NOT NULL AUTO_INCREMENT, `email` varchar(96) NOT NULL, `status` tinyint(1) NOT NULL DEFAULT '1', `ip` varchar(45) NOT NULL DEFAULT '', `date_added` datetime NOT NULL, PRIMARY KEY (`subscriber_id`), UNIQUE KEY `email` (`email`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
		$this->db->query("INSERT INTO `" . DB_PREFIX . "tiarecolor_subscriber` SET email = '" . $this->db->escape($email) . "', status = '1', ip = '" . $this->db->escape(substr((string)$ip, 0, 45)) . "', date_added = NOW() ON DUPLICATE KEY UPDATE status = '1'");
		$this->db->query("UPDATE `" . DB_PREFIX . "customer` SET newsletter = '1' WHERE LCASE(email) = '" . $this->db->escape($email) . "'");
	}
}
