<?php
/**
 * Tiarecolor — листи з адмінки в оформленні сайту (бонусні бали, баланс, повернення, підтвердження акаунта, пароль).
 * Подія admin/view/mail/*\/after: шаблон extension/tiarecolor/mail/<назва>.twig або текст стандартного листа + шапка й підвал сайту.
 */
class ControllerExtensionTiarecolorMail extends Controller {
	public function view(&$route, &$args, &$output) {
		require_once(DIR_SYSTEM . 'library/tiarecolor/mail.php');
		require_once(DIR_SYSTEM . 'library/tiarecolor/settings.php');

		if (!TiarecolorMail::active()) {
			return;   // модифікатори не оновлені: листи лишаються текстовими
		}

		$name = basename($route);

		try {
			$this->load->model('extension/module/tiarecolor');

			$settings = TiarecolorSettings::upgrade($this->model_extension_module_tiarecolor->getSettings());
			$url = $this->config->get('config_secure') ? HTTPS_CATALOG : HTTP_CATALOG;
			$brand = TiarecolorMail::brand($settings, $this->config->get('config_name'), $url);

			$data = (array)$args;
			$data['m'] = TiarecolorMail::styles();
			$data['brand'] = $brand;
			$data['tc_bonus'] = $brand['url'] . 'index.php?route=account/transaction';
			$data['tc_code'] = isset($data['text_redeem']) && preg_match('/<b>([^<]+)<\/b>/', $data['text_redeem'], $match) ? $match[1] : '';   // подарунковий сертифікат

			if (is_file(DIR_TEMPLATE . 'extension/tiarecolor/mail/' . $name . '.twig')) {
				$body = $this->load->view('extension/tiarecolor/mail/' . $name, $data);
			} elseif (stripos($output, '<html') !== false) {
				return;
			} else {
				$body = TiarecolorMail::fromText($output);
			}

			$subjects = array(
				'reward'           => 'Бонусні бали оновлено',
				'transaction'      => 'Tiare bonus: баланс змінено',
				'return'           => 'Повернення' . (isset($data['return_id']) ? ' №' . $data['return_id'] : '') . ': статус оновлено',
				'customer_approve' => 'Ваш акаунт активовано',
				'customer_deny'    => 'Реєстрацію не підтверджено',
				'forgotten'        => 'Відновлення пароля адмінки',
				'voucher'          => 'Вам подарували сертифікат'
			);
			$subject = isset($subjects[$name]) ? $subjects[$name] : '';

			$output = TiarecolorMail::layout($brand, $subject !== '' ? $subject : $brand['name'], $body, '', $subject);
		} catch (\Throwable $e) {
			$this->log->write('Tiarecolor: оформлення листа ' . $name . ' — ' . $e->getMessage());
		}
	}
}
