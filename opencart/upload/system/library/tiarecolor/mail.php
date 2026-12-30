<?php
/**
 * Tiarecolor — листи магазину у фірмовому оформленні (спільне для вітрини й адмінки).
 *
 * Як працює:
 *  - подія view/mail/*\/after (вітрина й адмінка) замінює текст стандартного листа OpenCart на HTML:
 *    шаблон extension/tiarecolor/mail/<назва>.twig (тіло листа) + layout() нижче (шапка з логотипом, підвал з контактами);
 *  - OpenCart надсилає більшість листів як текст (setText). Модифікатор system/tiarecolor.ocmod.xml (Mail::send) бачить,
 *    що «текст» — це HTML-лист, переносить його в HTML-частину й додає текстову версію (parts()).
 *    Поки модифікатори не оновлені, такі листи лишаються звичайним текстом (active()).
 *  - листи теми (контакти, заявки майстрів) збирають HTML самі — layout() + text().
 */
class TiarecolorMail {
	const MARK = '<!-- tiarecolor-mail -->';
	const FONT = "font-family:'Ysabeau Infant','Helvetica Neue',Helvetica,Arial,sans-serif;";

	/* Стилі для шаблонів листів (лише інлайн — поштові клієнти ігнорують зовнішні стилі) */
	public static function styles() {
		$f = self::FONT;

		return array(
			'font'   => $f,
			'label'  => $f . 'margin:0 0 10px;font-size:11px;line-height:14px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#78838f;',
			'h1'     => $f . 'margin:0 0 14px;font-size:26px;line-height:30px;font-weight:700;letter-spacing:.02em;text-transform:uppercase;color:#0e0e0e;',
			'h2'     => $f . 'margin:0 0 12px;font-size:16px;line-height:20px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#0e0e0e;',
			'p'      => $f . 'margin:0 0 14px;font-size:15px;line-height:23px;color:#222222;',
			'small'  => $f . 'margin:0;font-size:13px;line-height:19px;color:#78838f;',
			'td'     => $f . 'font-size:15px;line-height:21px;color:#222222;',
			'muted'  => $f . 'font-size:13px;line-height:18px;color:#78838f;',
			'strong' => 'font-weight:700;color:#0e0e0e;',
			'link'   => 'color:#222222;text-decoration:underline;',
			'accent' => 'color:#222222;',
			'btn'    => $f . 'display:inline-block;padding:15px 34px;border-radius:999px;background:#222222;color:#ffffff;font-size:13px;line-height:16px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;text-decoration:none;',
			'btn2'   => $f . 'display:inline-block;padding:15px 34px;border-radius:999px;background:#facacd;color:#222222;font-size:13px;line-height:16px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;text-decoration:none;',
			'badge'  => $f . 'display:inline-block;padding:5px 12px;border-radius:999px;background:#fcd9da;color:#222222;font-size:12px;line-height:14px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;white-space:nowrap;',
			'card'   => 'background:#f9f6f4;border-radius:16px;',
			'note'   => $f . 'margin:0 0 22px;padding:16px 18px;border-radius:14px;background:#fcd9da;font-size:14px;line-height:21px;color:#222222;',
			'line'   => 'border-top:1px solid #ebe2dc;',
			'thumb'  => 'display:block;width:64px;height:64px;border-radius:12px;background:#f9f6f4;object-fit:contain;'
		);
	}

	/* Дані бренду для шапки й підвалу: з налаштувань теми (телефони, e-mail, графік, соцмережі) */
	public static function brand($settings, $name, $url, $links = array()) {
		$url = rtrim($url, '/') . '/';
		$phones = array_values(array_filter((array)(isset($settings['phones']) ? $settings['phones'] : array())));
		$phone = $phones ? html_entity_decode($phones[0], ENT_QUOTES, 'UTF-8') : '';
		$socials = isset($settings['socials']) ? (array)$settings['socials'] : array();

		return array(
			'name'      => html_entity_decode($name, ENT_QUOTES, 'UTF-8'),
			'url'       => $url,
			'logo'      => $url . 'image/catalog/tiarecolor/mail/logo.png',
			'phone'     => $phone,
			'phone_href'=> 'tel:' . preg_replace('/[^\d+]/', '', $phone),
			'email'     => isset($settings['email']) ? html_entity_decode($settings['email'], ENT_QUOTES, 'UTF-8') : '',
			'schedule'  => isset($settings['schedule']) ? html_entity_decode($settings['schedule'], ENT_QUOTES, 'UTF-8') : '',
			'instagram' => !empty($socials['instagram']) ? $socials['instagram'] : '',
			'links'     => array_map(function ($u) { return html_entity_decode($u, ENT_QUOTES, 'UTF-8'); }, array_merge(array(
				'catalog' => $url,
				'sale'    => $url . 'index.php?route=product/special',
				'account' => $url . 'index.php?route=account/account'
			), array_filter($links)))
		);
	}

	/* Повний HTML-лист: шапка з логотипом, біла картка з тілом, підвал з контактами */
	public static function layout($brand, $title, $body, $preheader = '', $subject = '') {
		// тексти з бази вже екрановані (&quot;), тому спершу розкодовуємо: інакше в темі листа стояло б «&quot;»
		$e = function ($s) {
			return htmlspecialchars(html_entity_decode((string)$s, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');
		};
		$f = self::FONT;
		$links = array();

		foreach (array('catalog' => 'Каталог', 'sale' => 'Акції', 'account' => 'Кабінет') as $key => $label) {
			if (!empty($brand['links'][$key])) {
				$links[] = '<a href="' . $e($brand['links'][$key]) . '" style="color:#222222;text-decoration:none;font-weight:700;">' . $label . '</a>';
			}
		}

		if ($brand['instagram']) {
			$links[] = '<a href="' . $e($brand['instagram']) . '" style="color:#222222;text-decoration:none;font-weight:700;">Instagram</a>';
		}

		$contacts = array();

		if ($brand['phone']) {
			$contacts[] = '<a href="' . $e($brand['phone_href']) . '" style="color:#222222;text-decoration:none;">' . $e($brand['phone']) . '</a>';
		}

		if ($brand['email']) {
			$contacts[] = '<a href="mailto:' . $e($brand['email']) . '" style="color:#222222;text-decoration:none;">' . $e($brand['email']) . '</a>';
		}

		$sep = '<span style="color:#d8cdc6;">&nbsp;&nbsp;·&nbsp;&nbsp;</span>';
		$pre = $preheader !== '' ? '<div style="display:none;max-height:0;max-width:0;overflow:hidden;opacity:0;mso-hide:all;">' . $e($preheader) . str_repeat('&#8199;&#65279;&#847; ', 60) . '</div>' : '';

		return '<!DOCTYPE html>
<html lang="uk" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="x-apple-disable-message-reformatting">
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<title>' . $e($title) . '</title>' . ($subject !== '' ? '
<meta name="tc-subject" content="' . $e($subject) . '">' : '') . '
<link href="https://fonts.googleapis.com/css2?family=Ysabeau+Infant:wght@400;600;700&amp;display=swap" rel="stylesheet">
<style>
body { margin: 0; padding: 0; -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
table { border-collapse: collapse; mso-table-lspace: 0; mso-table-rspace: 0; }
img { border: 0; outline: none; text-decoration: none; -ms-interpolation-mode: bicubic; }
a { color: #222222; }
@media (max-width: 620px) {
  .tc-lbl { width: 96px !important; padding-right: 10px !important; }
  .tc-wrap { width: 100% !important; }
  .tc-body { padding: 30px 20px 26px !important; }
  .tc-h1 { font-size: 22px !important; line-height: 26px !important; }
  .tc-col { display: block !important; width: auto !important; }
  .tc-gap { display: block !important; width: auto !important; height: 12px !important; }
  .tc-btn { display: block !important; text-align: center !important; }
}
</style>
</head>
<body style="margin:0;padding:0;background:#f9f6f4;">
' . self::MARK . '
' . $pre . '
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f9f6f4;">
  <tr>
    <td align="center" style="padding:32px 12px 36px;">
      <table role="presentation" class="tc-wrap" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px;max-width:600px;">
        <tr>
          <td align="center" style="padding:4px 0 26px;">
            <a href="' . $e($brand['url']) . '" style="text-decoration:none;"><img src="' . $e($brand['logo']) . '" width="168" height="37" alt="' . $e($brand['name']) . '" style="display:block;width:168px;height:37px;border:0;' . $f . 'font-size:22px;color:#222222;"></a>
          </td>
        </tr>
        <tr>
          <td class="tc-body" style="padding:40px 44px 36px;background:#ffffff;border-radius:20px;">
' . $body . '
          </td>
        </tr>
        <tr>
          <td align="center" style="padding:28px 16px 0;' . $f . 'font-size:13px;line-height:20px;color:#78838f;">
            ' . ($links ? '<p style="margin:0 0 12px;font-size:12px;line-height:16px;letter-spacing:.08em;text-transform:uppercase;">' . implode($sep, $links) . '</p>' : '') . '
            ' . ($contacts ? '<p style="margin:0 0 4px;font-size:14px;line-height:20px;">' . implode($sep, $contacts) . '</p>' : '') . '
            ' . ($brand['schedule'] ? '<p style="margin:0 0 14px;">' . $e($brand['schedule']) . '</p>' : '') . '
            <p style="margin:0;font-size:12px;line-height:18px;color:#9ea2a7;">© ' . date('Y') . ' ' . $e($brand['name']) . ' — професійна косметика для волосся.<br>Лист надіслано автоматично з сайту <a href="' . $e($brand['url']) . '" style="color:#9ea2a7;">' . $e(preg_replace('#^https?://|/$#', '', $brand['url'])) . '</a>.</p>
          </td>
        </tr>
      </table>
    </td>
  </tr>
</table>
</body>
</html>';
	}

	/* Коментар до замовлення (інструкція способу оплати, коментар менеджера) → ['title' => …, 'lines' => [абзаци]]:
	   <br> і порожні рядки → абзаци, повтори (абзац, що вже є в попередньому) прибираються,
	   перший абзац = назва способу оплати → заголовок блоку */
	public static function note($comment, $title = '') {
		$text = html_entity_decode((string)$comment, ENT_QUOTES, 'UTF-8');
		$text = preg_replace('/<br\s*\/?>\r?\n?/i', "\n", $text);
		$text = trim(strip_tags(str_replace(array("\r\n", "\r"), "\n", $text)));

		if ($text === '') {
			return array();
		}

		$lines = array();

		foreach (preg_split('/\n\s*\n/', $text) as $line) {
			$line = trim(preg_replace('/[ \t]+/', ' ', $line));

			if ($line === '') {
				continue;
			}

			foreach ($lines as $prev) {
				if (mb_stripos($prev, $line) !== false) {
					continue 2;
				}
			}

			$lines[] = $line;
		}

		$head = '';
		$title = trim(html_entity_decode(strip_tags((string)$title), ENT_QUOTES, 'UTF-8'));

		if ($title !== '' && count($lines) > 1 && mb_strtolower($lines[0]) == mb_strtolower($title)) {
			$head = array_shift($lines);
		}

		return array('title' => $head, 'lines' => $lines);
	}

	/* Звичайний текстовий лист → тіло HTML-листа (абзаци, посилання клікабельні) */
	public static function fromText($text) {
		$m = self::styles();
		$text = trim(str_replace(array("\r\n", "\r"), "\n", html_entity_decode((string)$text, ENT_QUOTES, 'UTF-8')));
		$out = '';

		foreach (preg_split("/\n{2,}/", $text) as $para) {
			$para = htmlspecialchars(trim($para), ENT_QUOTES, 'UTF-8');
			$para = preg_replace('#(https?://[^\s<]+)#u', '<a href="$1" style="' . $m['link'] . '">$1</a>', $para);
			$out .= '<p style="' . $m['p'] . '">' . nl2br($para, false) . '</p>' . "\n";
		}

		return $out;
	}

	/* HTML-лист → текстова версія (для клієнтів без HTML і для антиспам-фільтрів) */
	public static function text($html) {
		$html = preg_replace('#<(head|style|script)\b.*?</\1>#is', '', $html);
		$html = preg_replace('#<div style="display:none.*?</div>#is', '', $html);
		$html = preg_replace_callback('#<a\b[^>]*href="([^"]+)"[^>]*>(.*?)</a>#is', function ($m) {
			$label = trim(strip_tags($m[2]));
			$href = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');

			// посилання-картинка (логотип, фото товару): лишаємо лише alt, без голої адреси
			if ($label === '') {
				return preg_match('/<img\b[^>]*alt="([^"]+)"/i', $m[2], $alt) ? $alt[1] : '';
			}

			if ($label === $href || strpos($href, 'mailto:') === 0 || strpos($href, 'tel:') === 0) {
				return $label !== '' ? $label : $href;
			}

			return $label . ' (' . $href . ')';
		}, $html);
		$html = preg_replace('#<br\s*/?>#i', "\n", $html);
		$html = preg_replace('#</(p|div|h[1-6]|tr|li|table)>#i', "\n\n", $html);
		$html = preg_replace('#</td>#i', '  ', $html);
		$text = html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');
		$text = preg_replace("/[ \t\x{00A0}]+/u", ' ', $text);
		$text = preg_replace("/ *\n */", "\n", $text);
		$text = preg_replace("/\n{3,}/", "\n\n", $text);

		return trim($text);
	}

	/* Для Mail::send (модифікатор): HTML-лист, переданий як текст, → HTML-частина + текстова версія */
	public static function parts($text, $html, $subject = '') {
		$doc = '';

		if (!$html && $text && strpos($text, self::MARK) !== false) {
			$doc = $text;
		} elseif ($html && !$text && strpos($html, self::MARK) !== false) {
			$doc = $html;
		}

		if ($doc === '') {
			return array($text, $html, $subject);
		}

		// тема листа, яку задав шаблон теми (<meta name="tc-subject">), замість стандартної «Магазин - …»
		if (preg_match('/<meta name="tc-subject" content="([^"]*)">/', $doc, $m)) {
			$subject = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
			$doc = str_replace($m[0], '', $doc);
		}

		return array(self::text($doc), $doc, $subject);
	}

	/* Картинки листа (логотип, фото товарів) вкладаються в сам лист — multipart/related з Content-ID, як у листах великих магазинів.
	   Так вони показуються одразу: без кнопки «Показати зображення» і навіть якщо поштовик не може завантажити картинку з сайту.
	   Викликається з драйверів пошти (system/library/mail/mail.php і smtp.php) через tiarecolor.ocmod.xml.
	   Повертає частину листа замість звичайного text/html або '' — лист не наш або картинок немає (тоді все як у OpenCart). */
	const INLINE_MAX = 30;

	public static function related($html, $boundary, $eol) {
		if (strpos($html, self::MARK) === false || !defined('DIR_IMAGE')) {
			return '';
		}

		$parts = array();
		$cids = array();

		$html = preg_replace_callback('/(<img\b[^>]*?\ssrc=")([^"]+)(")/i', function ($m) use (&$parts, &$cids) {
			$file = self::imageFile(html_entity_decode($m[2], ENT_QUOTES, 'UTF-8'));

			if ($file === '') {
				return $m[0];
			}

			if (!isset($cids[$file])) {
				$image = count($parts) < self::INLINE_MAX ? self::imageData($file) : null;

				if (!$image) {
					return $m[0];
				}

				$cids[$file] = 'tc' . (count($parts) + 1) . '.' . substr(md5($file), 0, 12) . '@tiarecolor';
				$parts[$cids[$file]] = $image;
			}

			return $m[1] . 'cid:' . $cids[$file] . $m[3];
		}, $html);

		if (!$parts) {
			return '';
		}

		$out  = 'Content-Type: multipart/related; boundary="' . $boundary . '"; type="text/html"' . $eol . $eol;
		$out .= '--' . $boundary . $eol;
		$out .= 'Content-Type: text/html; charset="utf-8"' . $eol;
		$out .= 'Content-Transfer-Encoding: base64' . $eol . $eol;
		$out .= chunk_split(base64_encode($html), 76, $eol) . $eol;

		foreach ($parts as $cid => $image) {
			$out .= '--' . $boundary . $eol;
			$out .= 'Content-Type: ' . $image['mime'] . '; name="' . $image['name'] . '"' . $eol;
			$out .= 'Content-Transfer-Encoding: base64' . $eol;
			$out .= 'Content-ID: <' . $cid . '>' . $eol;
			$out .= 'Content-Disposition: inline; filename="' . $image['name'] . '"' . $eol . $eol;
			$out .= chunk_split(base64_encode($image['data']), 76, $eol);
		}

		return $out . '--' . $boundary . '--' . $eol;
	}

	// адреса картинки сайту (…/image/…) → файл у папці image/; '' — чужа адреса або файлу немає
	private static function imageFile($src) {
		$path = (string)parse_url($src, PHP_URL_PATH);
		$pos = strpos($path, '/image/');

		if ($pos === false) {
			return '';
		}

		$rel = rawurldecode(substr($path, $pos + 7));

		if ($rel === '' || strpos($rel, '..') !== false || strpos($rel, "\0") !== false) {
			return '';
		}

		$file = DIR_IMAGE . $rel;
		$root = realpath(DIR_IMAGE);
		$real = realpath($file);

		return $real && $root && strpos($real, $root) === 0 && is_file($real) ? $real : '';
	}

	// вміст картинки для листа; WebP (фото товарів) → JPEG на фоні мініатюри: WebP не показують Outlook і частина поштовиків
	private static function imageData($file) {
		$types = array('png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp');
		$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));

		if (!isset($types[$ext]) || filesize($file) > 512000) {
			return null;
		}

		$name = preg_replace('/[^\w.\-]+/', '_', basename($file));

		if ($ext == 'webp' && function_exists('imagecreatefromwebp')) {
			$src = @imagecreatefromwebp($file);

			if ($src) {
				$w = imagesx($src);
				$h = imagesy($src);
				$dst = imagecreatetruecolor($w, $h);
				imagefill($dst, 0, 0, imagecolorallocate($dst, 0xf9, 0xf6, 0xf4));
				imagecopy($dst, $src, 0, 0, 0, 0, $w, $h);
				ob_start();
				imagejpeg($dst, null, 88);
				$data = ob_get_clean();
				imagedestroy($src);
				imagedestroy($dst);

				if ($data) {
					return array('mime' => 'image/jpeg', 'data' => $data, 'name' => preg_replace('/\.webp$/i', '.jpg', $name));
				}
			}
		}

		$data = @file_get_contents($file);

		return $data === false ? null : array('mime' => $types[$ext], 'data' => $data, 'name' => $name);
	}

	/* Чи оновлені модифікатори (без них текстові листи OpenCart не можна підміняти на HTML) */
	public static function active() {
		if (!defined('DIR_MODIFICATION')) {
			return false;
		}

		$file = DIR_MODIFICATION . 'system/library/mail.php';

		return is_file($file) && strpos(file_get_contents($file), 'TiarecolorMail') !== false;
	}

	/* Надіслати HTML-лист теми з налаштуваннями пошти OpenCart */
	public static function send($config, $to, $subject, $html, $reply_to = '', $attachments = array()) {
		$mail = new Mail($config->get('config_mail_engine'));
		$mail->parameter = $config->get('config_mail_parameter');
		$mail->smtp_hostname = $config->get('config_mail_smtp_hostname');
		$mail->smtp_username = $config->get('config_mail_smtp_username');
		$mail->smtp_password = html_entity_decode($config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8');
		$mail->smtp_port = $config->get('config_mail_smtp_port');
		$mail->smtp_timeout = $config->get('config_mail_smtp_timeout');
		$mail->setTo($to);
		$mail->setFrom($config->get('config_email'));

		if ($reply_to) {
			$mail->setReplyTo($reply_to);
		}

		$mail->setSender(html_entity_decode($config->get('config_name'), ENT_QUOTES, 'UTF-8'));
		$mail->setSubject($subject);
		$mail->setHtml($html);
		$mail->setText(self::text($html));

		foreach ($attachments as $file) {
			$mail->addAttachment($file);
		}

		$mail->send();
	}

	/* Рядки «назва — значення» для службових листів (заявки, контакти) */
	public static function rows($rows) {
		$m = self::styles();
		$out = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 22px;' . $m['card'] . '">';

		foreach ($rows as $label => $value) {
			if ($value === '' || $value === null) {
				continue;
			}

			$out .= '<tr><td class="tc-lbl" style="padding:12px 18px 0;' . $m['muted'] . 'width:150px;line-height:21px;vertical-align:top;">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</td>'
				. '<td style="padding:12px 18px 0 0;' . $m['td'] . 'vertical-align:top;">' . $value . '</td></tr>';
		}

		return $out . '<tr><td colspan="2" style="height:12px;line-height:12px;font-size:0;">&nbsp;</td></tr></table>';
	}
}
