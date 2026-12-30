<?php
/**
 * Tiarecolor — чи можна замовити товар: залишок на складі й ціна.
 * Питають: кнопка «Купити» (подія checkout/cart/add), кількість у кошику (ajax/cart_update), сторінка кошика й оформлення.
 */
class ModelExtensionTiarecolorStock extends Model {
	const ASK = 'Ціну на цей товар підкаже менеджер. Натисніть «Уточнити ціну» на сторінці товару.';

	/** Замовляти понад залишок дозволено (Система → Налаштування → Опції → «Замовлення товарів, яких немає на складі») */
	public function over() {
		return (bool)$this->config->get('config_stock_checkout');
	}

	/** Залишок товару й обраних варіантів і скільки з нього вже в кошику; $skip — рядок кошика, якому міняють кількість */
	private function count($product_id, $values, $skip) {
		$row = $this->db->query("SELECT quantity FROM " . DB_PREFIX . "product WHERE product_id = '" . (int)$product_id . "'")->row;
		$stock = $row ? max(0, (int)$row['quantity']) : 0;
		$in = 0;
		$in_values = array();

		foreach ($this->cart->getProducts() as $item) {
			if ((int)$item['cart_id'] == (int)$skip || (int)$item['product_id'] != (int)$product_id) {
				continue;
			}

			$in += (int)$item['quantity'];

			foreach ($item['option'] as $option) {
				$id = (int)$option['product_option_value_id'];
				$in_values[$id] = (isset($in_values[$id]) ? $in_values[$id] : 0) + (int)$item['quantity'];
			}
		}

		$left = $stock - $in;

		foreach (array_unique(array_filter(array_map('intval', (array)$values))) as $id) {
			$value = $this->db->query("SELECT quantity FROM " . DB_PREFIX . "product_option_value WHERE product_option_value_id = '" . $id . "' AND product_id = '" . (int)$product_id . "' AND subtract = '1'")->row;

			if ($value) {
				$used = isset($in_values[$id]) ? $in_values[$id] : 0;

				if ((int)$value['quantity'] - $used < $left) {
					$left = (int)$value['quantity'] - $used;
					$stock = max(0, (int)$value['quantity']);
					$in = $used;
				}
			}
		}

		return array('stock' => $stock, 'in' => $in, 'left' => max(0, $left));
	}

	/** Скільки штук можна поставити в цьому рядку кошика (або на сторінці товару) */
	public function limit($product_id, $values = array(), $skip = 0) {
		if ($this->over()) {
			return 999;
		}

		$count = $this->count($product_id, $values, $skip);

		return min(999, $count['left']);
	}

	/** Чому цю кількість не можна покласти в кошик; порожньо — можна */
	public function refuse($product_id, $quantity, $values = array(), $skip = 0) {
		if ($this->priceless(array($product_id))) {
			return self::ASK;
		}

		if ($this->over()) {
			return '';
		}

		$count = $this->count($product_id, $values, $skip);

		if ((int)$quantity <= $count['left']) {
			return '';
		}

		if (!$count['stock']) {
			return 'Цього товару зараз немає в наявності.';
		}

		$text = 'В наявності лише ' . $count['stock'] . ' шт.';

		if ($count['in'] >= $count['stock']) {
			return $text . ' — усе вже у вашому кошику.';
		}

		return $text . ($count['in'] > 0 ? ', з них у вашому кошику вже ' . $count['in'] . '.' : '');
	}

	/** Які з цих товарів ще без ціни: на сайті в них «Уточнити ціну», замовити їх не можна */
	public function priceless($product_ids) {
		$ids = array_unique(array_filter(array_map('intval', (array)$product_ids)));

		if (!$ids) {
			return array();
		}

		return array_map('intval', array_column($this->db->query("SELECT product_id FROM " . DB_PREFIX . "product WHERE price <= 0 AND product_id IN (" . implode(',', $ids) . ")")->rows, 'product_id'));
	}

	/** У кошику є товар без ціни */
	public function cartPriceless() {
		return (bool)$this->priceless(array_column($this->cart->getProducts(), 'product_id'));
	}
}
