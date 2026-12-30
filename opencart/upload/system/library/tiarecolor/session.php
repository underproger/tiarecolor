<?php
/**
 * Сеанс у запитах, що лише читають: підказки пошуку, міста й відділення «Нової Пошти».
 *
 * OpenCart читає сеанс на початку запиту, а наприкінці записує його цілком. Підказки йдуть одночасно з іншими діями — входом, галочкою бонусів,
 * підтвердженням замовлення, — і якщо закінчуються пізніше, то стирають щойно збережене. Тому перед записом беремо найсвіжіший сеанс.
 */
class TiarecolorSession {
	/** $key — що додати до свіжого сеансу від цього запиту */
	public static function fresh($session, $key = '') {
		if (!$session->getId()) {
			return;
		}

		$mine = $key !== '' && isset($session->data[$key]) ? (array)$session->data[$key] : array();

		$session->start($session->getId());

		if (!is_array($session->data)) {
			$session->data = array();
		}

		if ($mine) {
			$session->data[$key] = $mine + (isset($session->data[$key]) ? (array)$session->data[$key] : array());
		}
	}
}
