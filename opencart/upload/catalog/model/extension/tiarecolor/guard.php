<?php
/**
 * Tiarecolor — захист форм від ботів і перебору без капчі: скільки спроб з однієї IP-адреси дозволено за певний час.
 * Записи старші за добу видаляються самі. Таблиці ще немає (не виконано SQL-оновлення) — форми працюють без обмеження.
 */
class ModelExtensionTiarecolorGuard extends Model {
	// дія => [скільки спроб, за скільки хвилин]
	private $rules = array(
		'login'     => array(15, 30),
		'register'  => array(8, 60),
		'forgotten' => array(6, 60),
		'review'    => array(8, 60),
		'contact'   => array(8, 60),
		'subscribe' => array(10, 60),
		'verify'    => array(6, 60),
		'return'    => array(10, 60),
		'np'        => array(600, 30)     // підказки «Нової Пошти»: з запасом на спільні адреси мобільних операторів
	);

	private function ip() {
		return substr(isset($this->request->server['REMOTE_ADDR']) ? (string)$this->request->server['REMOTE_ADDR'] : '', 0, 45);
	}

	/** true — можна; рахує й цю спробу */
	public function allow($kind) {
		if (!isset($this->rules[$kind])) {
			return true;
		}

		list($limit, $minutes) = $this->rules[$kind];

		try {
			$query = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "tiarecolor_guard` WHERE kind = '" . $this->db->escape($kind) . "' AND ip = '" . $this->db->escape($this->ip()) . "' AND date_added > DATE_SUB(NOW(), INTERVAL " . (int)$minutes . " MINUTE)");

			if ((int)$query->row['total'] >= $limit) {
				return false;
			}

			$this->db->query("INSERT INTO `" . DB_PREFIX . "tiarecolor_guard` SET kind = '" . $this->db->escape($kind) . "', ip = '" . $this->db->escape($this->ip()) . "', date_added = NOW()");

			if (mt_rand(1, 50) == 1) {
				$this->db->query("DELETE FROM `" . DB_PREFIX . "tiarecolor_guard` WHERE date_added < DATE_SUB(NOW(), INTERVAL 1 DAY)");
			}
		} catch (Exception $e) {
			return true;
		}

		return true;
	}

	/** Успішна дія (вхід) — спроби цієї адреси більше не рахуються */
	public function clear($kind) {
		try {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "tiarecolor_guard` WHERE kind = '" . $this->db->escape($kind) . "' AND ip = '" . $this->db->escape($this->ip()) . "'");
		} catch (Exception $e) {
			return;
		}
	}
}
