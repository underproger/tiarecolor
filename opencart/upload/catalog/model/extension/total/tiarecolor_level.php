<?php
/**
 * Tiarecolor — накопичувальна знижка (розширення «Підсумки замовлення»).
 * Відсоток — за рівнем покупця: сума його оплачених замовлень, окремі рівні для роздрібних покупців і майстрів
 * (налаштування теми → «Бонуси й майстри»). Діє автоматично для покупців з акаунтом; гостям — ні.
 */
class ModelExtensionTotalTiarecolorLevel extends Model {
	public function getTotal($total) {
		$this->load->model('extension/tiarecolor/theme');

		$m = $this->model_extension_tiarecolor_theme;
		$level = $m->level();

		if (!$level || !$level['active'] || $level['percent'] <= 0) {
			return;
		}

		$base = 0.0;
		$skip = $m->get('discount_skip_special') ? $this->saleProducts() : array();

		foreach ($this->cart->getProducts() as $product) {
			if (!isset($skip[(int)$product['product_id']])) {
				$base += (float)$product['total'];
			}
		}

		// до цілої гривні: ціни на сайті без копійок, і сума «До сплати» має збігатися з тією, яку спише банк
		$discount = round(min($base, (float)$total['total']) * $level['percent'] / 100);

		if ($discount <= 0) {
			return;
		}

		$total['totals'][] = array(
			'code'       => 'tiarecolor_level',
			'title'      => 'Накопичувальна знижка ' . $m->pct($level['percent']) . '%',
			'value'      => -$discount,
			'sort_order' => (int)$this->config->get('total_tiarecolor_level_sort_order')
		);

		$total['total'] -= $discount;
	}

	// товари з розділу «Акції»: діюча акційна ціна для роздрібної групи. Не config_customer_group_id: у майстра, який увійшов, це його група, і «акцією» ставали б усі ціни майстра
	private function saleProducts() {
		$query = $this->db->query("SELECT DISTINCT product_id FROM " . DB_PREFIX . "product_special WHERE customer_group_id = '" . (int)$this->model_extension_tiarecolor_theme->retailGroup() . "' AND (date_start = '0000-00-00' OR date_start <= NOW()) AND (date_end = '0000-00-00' OR date_end > NOW())");
		$ids = array();

		foreach ($query->rows as $row) {
			$ids[(int)$row['product_id']] = true;
		}

		return $ids;
	}
}
