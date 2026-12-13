<?php
/**
 * Текст статті з редактора адмінки (Summernote) → розмітка блогу теми (як в article.html). HTML клієнту не потрібен:
 *  - шрифти, розміри, кольори, класи й стилі (зокрема вставлені з Word / Google Docs) прибираються;
 *  - «Заголовок 1» стає H2 (H1 на сторінці — назва статті); H2 — розділи змісту, якорі ставляться самі;
 *  - таблиця: перший рядок — шапка; на телефоні таблиця прокручується вбік;
 *  - фото окремим абзацом — блок фото (вертикальне — до 400 px, горизонтальне — на ширину тексту);
 *    абзац курсивом одразу під фото — підпис;
 *  - «Цитата»: останній рядок, що починається з «—», — автор цитати;
 *  - абзац, що починається з «Порада:», «Важливо:», «Увага:», «Зверніть увагу:», «Примітка:» — виділений блок «Порада»;
 *  - відео YouTube / Vimeo (кнопка «Відео») — адаптивний блок 16:9; зовнішні посилання відкриваються в новій вкладці.
 * Уже оформлений HTML (figure, thead, cite) лишається як є.
 */
class TiarecolorProse {
	const TIP = '/^(\s*)((?:Порада майстра|Порада|Важливо|Увага|Зверніть увагу|Примітка|Лайфхак)\s*[.:!—–-])/u';

	private static $keep = array('p', 'h2', 'h3', 'h4', 'strong', 'em', 'u', 's', 'a', 'ul', 'ol', 'li', 'blockquote', 'cite', 'table', 'thead', 'tbody', 'tfoot',
		'tr', 'td', 'th', 'img', 'figure', 'figcaption', 'br', 'iframe', 'hr', 'sup', 'sub', 'code', 'pre');
	private static $drop = array('script', 'style', 'meta', 'link', 'title', 'svg', 'caption', 'colgroup', 'col', 'button', 'input', 'select', 'textarea', 'form',
		'noscript', 'object', 'embed', 'video', 'audio', 'head');
	private static $rename = array('h1' => 'h2', 'h5' => 'h4', 'h6' => 'h4', 'b' => 'strong', 'i' => 'em', 'strike' => 's', 'del' => 's');
	private static $attrs = array('a' => array('href', 'title'), 'img' => array('src', 'alt', 'title'), 'td' => array('colspan', 'rowspan'), 'th' => array('colspan', 'rowspan'),
		'iframe' => array('src', 'title', 'allow', 'allowfullscreen'));
	private static $inline = array('strong', 'em', 'u', 's', 'a', 'br', 'img', 'code', 'sup', 'sub', 'cite');

	private $doc;
	private $image;
	private $host;

	/**
	 * @param string   $html  текст статті (вже html_entity_decode)
	 * @param callable $image function ($src) → array('url' => …, 'width' => …, 'height' => …) або null (картинка не з сайту)
	 * @param string   $host  домен сайту — посилання на інші домени відкриваються в новій вкладці
	 * @return array   array('html' => …, 'toc' => array(array('id' => …, 'text' => …)))
	 */
	public static function render($html, $image = null, $host = '') {
		if (!class_exists('DOMDocument') || trim($html) === '') {
			return array('html' => $html, 'toc' => array());
		}

		$self = new self();
		$self->image = $image;
		$self->host = strtolower(preg_replace('/^www\./', '', (string)$host));

		return $self->run($html);
	}

	private function run($html) {
		$this->doc = new DOMDocument('1.0', 'UTF-8');
		$previous = libxml_use_internal_errors(true);
		$this->doc->loadHTML('<?xml encoding="UTF-8"?><html><body><div>' . $html . '</div></body></html>', LIBXML_NONET);
		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		$root = $this->doc->getElementsByTagName('body')->item(0)->firstChild;

		$this->clean($root);
		$this->wrapInline($root);

		foreach ($this->all($root, 'blockquote') as $quote) {
			$this->wrapInline($quote);
		}

		$this->empties($root);
		$this->links($root);
		$this->videos($root);
		$this->tables($root);
		$this->images($root);
		$this->quotes($root);
		$this->tips($root);
		$toc = $this->headings($root);

		$out = '';

		foreach ($root->childNodes as $node) {
			$out .= $this->doc->saveHTML($node) . ($node instanceof DOMElement ? "\n" : '');
		}

		return array('html' => trim($out), 'toc' => $toc);
	}

	/* --- очищення: зайві теги, стилі, класи; b/i → strong/em; div/span/font — розгортаються --- */
	private function clean(DOMNode $node) {
		for ($child = $node->firstChild; $child; $child = $next) {
			$next = $child->nextSibling;

			if ($child instanceof DOMComment || $child instanceof DOMProcessingInstruction) {
				$node->removeChild($child);
				continue;
			}

			if (!$child instanceof DOMElement) {
				continue;
			}

			$tag = strtolower($child->nodeName);

			if (in_array($tag, self::$drop) || strpos($tag, ':') !== false && $child->textContent === '') {
				$node->removeChild($child);
				continue;
			}

			// Google Docs загортає весь вставлений текст у <b style="font-weight:normal">
			if (in_array($tag, array('b', 'strong')) && preg_match('/font-weight\s*:\s*(normal|400)/i', $child->getAttribute('style'))) {
				$first = $child->firstChild;
				$this->unwrap($child);
				$next = $first ?: $next;
				continue;
			}

			// жирний / курсив, заданий стилем (Google Docs, Word): <span style="font-weight:700"> → strong, font-style:italic → em
			if ($tag == 'span') {
				$style = strtolower($child->getAttribute('style'));
				$bold = preg_match('/font-weight\s*:\s*(bold|[6-9]00)/', $style);
				$italic = preg_match('/font-style\s*:\s*italic/', $style);

				if ($bold || $italic) {
					$child->removeAttribute('style');

					if ($bold && $italic) {
						$em = $this->doc->createElement('em');

						while ($child->firstChild) {
							$em->appendChild($child->firstChild);
						}

						$child->appendChild($em);
					}

					$child = $this->renameTo($child, $bold ? 'strong' : 'em');
					$tag = $bold ? 'strong' : 'em';
				}
			}

			// блок-обгортка (div, section…) з одним рядком тексту → абзац; з блоками всередині — розгортається
			if (in_array($tag, array('div', 'section', 'article', 'header', 'footer', 'main', 'center', 'address')) && !$this->hasBlocks($child)) {
				$child = $this->renameTo($child, 'p');
				$tag = 'p';
			}

			if (isset(self::$rename[$tag])) {
				$child = $this->renameTo($child, self::$rename[$tag]);
				$tag = self::$rename[$tag];
			}

			if (!in_array($tag, self::$keep)) {
				$first = $child->firstChild;
				$this->unwrap($child);
				$next = $first ?: $next;
				continue;
			}

			$allowed = isset(self::$attrs[$tag]) ? self::$attrs[$tag] : array();

			for ($i = $child->attributes->length - 1; $i >= 0; $i--) {
				$name = $child->attributes->item($i)->nodeName;

				if (!in_array(strtolower($name), $allowed)) {
					$child->removeAttribute($name);
				}
			}

			$this->clean($child);
		}
	}

	/* --- текст і рядкові теги поза абзацами → абзаци --- */
	private function wrapInline(DOMElement $parent) {
		$run = array();
		$nodes = iterator_to_array($parent->childNodes);
		$nodes[] = null;

		foreach ($nodes as $node) {
			$inline = $node && ($node instanceof DOMText || $node instanceof DOMElement && in_array($node->nodeName, self::$inline));

			if ($inline) {
				$run[] = $node;
				continue;
			}

			if ($run) {
				$text = '';

				foreach ($run as $item) {
					$text .= $item instanceof DOMElement && $item->nodeName == 'img' ? 'img' : $item->textContent;
				}

				if ($this->blank($text)) {
					foreach ($run as $item) {
						if ($item->nodeName != 'img') {
							$parent->removeChild($item);
						}
					}
				}

				if (!$this->blank($text)) {
					$p = $this->doc->createElement('p');
					$parent->insertBefore($p, $run[0]);

					foreach ($run as $item) {
						$p->appendChild($item);
					}
				}

				$run = array();
			}
		}
	}

	/* --- порожні абзаци й заголовки, <br> на краях абзаців --- */
	private function empties(DOMElement $root) {
		foreach ($this->all($root, array('p', 'h2', 'h3', 'h4', 'li', 'figcaption')) as $el) {
			foreach (array('firstChild', 'lastChild') as $side) {
				while ($el->$side && ($el->$side->nodeName == 'br' || $el->$side instanceof DOMText && $this->blank($el->$side->textContent))) {
					$el->removeChild($el->$side);
				}
			}

			if ($this->blank($el->textContent) && !$this->has($el, array('img', 'iframe'))) {
				$el->parentNode->removeChild($el);
			}
		}

		// абзац в одну комірку таблиці чи пункт списку — без зайвих відступів
		foreach ($this->all($root, array('td', 'th', 'li')) as $cell) {
			if ($cell->childNodes->length == 1 && $cell->firstChild->nodeName == 'p') {
				$this->unwrap($cell->firstChild);
			}
		}
	}

	/* --- посилання: без javascript:, зовнішні — у новій вкладці --- */
	private function links(DOMElement $root) {
		foreach ($this->all($root, 'a') as $a) {
			$href = trim($a->getAttribute('href'));

			if ($href === '' || preg_match('/^\s*(javascript|data|vbscript):/i', $href)) {
				$this->unwrap($a);
				continue;
			}

			$host = strtolower(preg_replace('/^www\./', '', (string)parse_url($href, PHP_URL_HOST)));

			if ($host !== '' && $this->host !== '' && $host !== $this->host) {
				$a->setAttribute('target', '_blank');
				$a->setAttribute('rel', 'noopener');
			}
		}
	}

	/* --- відео: лише YouTube / Vimeo, блок 16:9 --- */
	private function videos(DOMElement $root) {
		foreach ($this->all($root, 'iframe') as $frame) {
			$src = $frame->getAttribute('src');

			if (!preg_match('#^(https?:)?//(www\.)?(youtube\.com|youtube-nocookie\.com|player\.vimeo\.com)/#i', $src)) {
				$frame->parentNode->removeChild($frame);
				continue;
			}

			$frame->setAttribute('loading', 'lazy');
			$frame->setAttribute('allowfullscreen', '');

			if (!$frame->getAttribute('title')) {
				$frame->setAttribute('title', 'Відео');
			}

			$box = $this->doc->createElement('div');
			$box->setAttribute('class', 'prose__video');
			$this->block($frame)->parentNode->insertBefore($box, $this->block($frame));
			$old = $this->block($frame);
			$box->appendChild($frame);

			if ($old !== $frame && $old->parentNode && $this->blank($old->textContent) && !$this->has($old, array('img', 'iframe'))) {
				$old->parentNode->removeChild($old);
			}
		}
	}

	/* --- таблиці: перший рядок — шапка, обгортка для прокрутки --- */
	private function tables(DOMElement $root) {
		foreach ($this->all($root, 'table') as $table) {
			if (!$this->all($table, 'th')) {
				$rows = $this->all($table, 'tr');

				if (count($rows) > 1) {
					$first = $rows[0];

					foreach (iterator_to_array($first->childNodes) as $cell) {
						if ($cell instanceof DOMElement && $cell->nodeName == 'td') {
							$th = $this->renameTo($cell, 'th');
							$th->setAttribute('scope', 'col');
						}
					}

					$thead = $this->doc->createElement('thead');
					$table->insertBefore($thead, $table->firstChild);
					$thead->appendChild($first);
				}
			}

			// короткі значення («40 vol», «1,5 %») не переносяться, довгий текст — переноситься
			foreach ($this->all($table, array('td', 'th')) as $cell) {
				if (mb_strlen(trim(str_replace("\xc2\xa0", ' ', $cell->textContent)), 'UTF-8') <= 12) {
					$cell->setAttribute('class', 'nw');
				}
			}

			foreach ($this->all($table, array('thead', 'tbody', 'tfoot')) as $part) {
				if (!$this->all($part, 'tr')) {
					$part->parentNode->removeChild($part);
				}
			}

			$block = $this->block($table);
			$wrap = $this->doc->createElement('div');
			$wrap->setAttribute('class', 'prose__table');
			$block->parentNode->insertBefore($wrap, $block);
			$wrap->appendChild($table);

			if ($block !== $table && $block->parentNode && $this->blank($block->textContent)) {
				$block->parentNode->removeChild($block);
			}
		}
	}

	/* --- фото окремим абзацом → блок фото; курсив під ним → підпис --- */
	private function images(DOMElement $root) {
		foreach ($this->all($root, 'img') as $img) {
			$info = $this->image ? call_user_func($this->image, $img->getAttribute('src')) : null;

			if ($info) {
				$img->setAttribute('src', $info['url']);
				$img->setAttribute('width', (int)$info['width']);
				$img->setAttribute('height', (int)$info['height']);
			}

			$img->setAttribute('loading', 'lazy');

			if (!$img->hasAttribute('alt')) {
				$img->setAttribute('alt', '');
			}

			$target = $img->parentNode->nodeName == 'a' ? $img->parentNode : $img;
			$p = $target->parentNode;

			if (!$p || $p->nodeName == 'figure' || $p->nodeName != 'p') {
				if ($p && $p->nodeName == 'figure') {
					$this->figureClass($p, $info);
				}

				continue;
			}

			// інший текст поруч — фото в рядку, лишаємо як є
			$text = '';

			foreach ($p->childNodes as $sibling) {
				if ($sibling !== $target && !($sibling instanceof DOMElement && $sibling->nodeName == 'br')) {
					$text .= $sibling instanceof DOMElement && $this->has($sibling, 'img') ? 'img' : $sibling->textContent;
				}
			}

			if (!$this->blank($text)) {
				continue;
			}

			$figure = $this->doc->createElement('figure');
			$this->figureClass($figure, $info);
			$p->parentNode->insertBefore($figure, $p);
			$figure->appendChild($target);

			if ($this->blank($p->textContent) && !$this->has($p, 'img')) {
				$after = $p->nextSibling;
				$p->parentNode->removeChild($p);
			} else {
				$after = $p;
			}

			// підпис: наступний абзац повністю курсивом
			$next = $after;

			while ($next && $next instanceof DOMText && $this->blank($next->textContent)) {
				$next = $next->nextSibling;
			}

			if ($next && $next->nodeName == 'p' && $this->italicOnly($next)) {
				$caption = $this->doc->createElement('figcaption', '');
				$caption->appendChild($this->doc->createTextNode(trim(preg_replace('/\s+/u', ' ', $next->textContent))));
				$figure->appendChild($caption);
				$next->parentNode->removeChild($next);

				if ($img->getAttribute('alt') === '') {
					$img->setAttribute('alt', $caption->textContent);
				}
			}
		}
	}

	private function figureClass(DOMElement $figure, $info) {
		// вертикальне фото — вузько, як у макеті; горизонтальне чи невідомого розміру — на ширину тексту
		$wide = !$info || (int)$info['width'] > (int)$info['height'] * 1.05;
		$figure->setAttribute('class', 'prose__figure' . ($wide ? ' prose__figure--wide' : ''));
	}

	private function italicOnly(DOMElement $p) {
		$em = null;

		foreach ($p->childNodes as $child) {
			if ($child instanceof DOMText && $this->blank($child->textContent)) {
				continue;
			}

			if ($child instanceof DOMElement && $child->nodeName == 'em' && !$em) {
				$em = $child;
				continue;
			}

			return false;
		}

		return $em && !$this->blank($em->textContent);
	}

	/* --- цитата: останній рядок «— Автор» → cite --- */
	private function quotes(DOMElement $root) {
		foreach ($this->all($root, 'blockquote') as $quote) {
			if ($this->all($quote, 'cite')) {
				continue;
			}

			$last = $quote->lastChild;

			while ($last && !$last instanceof DOMElement) {
				$last = $last->previousSibling;
			}

			if ($last && $last->nodeName == 'p' && $last->previousSibling && preg_match('/^\s*[—–-]\s*(.+)$/su', $last->textContent, $m)) {
				$cite = $this->doc->createElement('cite');
				$cite->appendChild($this->doc->createTextNode(trim($m[1])));
				$quote->replaceChild($cite, $last);
			}
		}
	}

	/* --- «Порада: …» → виділений блок --- */
	private function tips(DOMElement $root) {
		foreach (iterator_to_array($root->childNodes) as $p) {
			if (!$p instanceof DOMElement || $p->nodeName != 'p' || !preg_match(self::TIP, $p->textContent)) {
				continue;
			}

			$first = $p->firstChild;

			while ($first instanceof DOMText && $this->blank($first->textContent)) {
				$first = $first->nextSibling;
			}

			if ($first instanceof DOMText && preg_match(self::TIP, $first->nodeValue, $m)) {
				// мітка не жирна — робимо жирною
				$rest = $this->substr($first->nodeValue, $this->len($m[0]));
				$strong = $this->doc->createElement('strong');
				$strong->appendChild($this->doc->createTextNode(trim($m[2])));
				$p->insertBefore($strong, $first);
				$first->nodeValue = ' ' . ltrim($rest);
			}

			$aside = $this->doc->createElement('aside');
			$aside->setAttribute('class', 'prose__tip');
			$svg = $this->doc->createElement('svg');
			$svg->setAttribute('class', 'icon icon--warning');
			$svg->setAttribute('aria-hidden', 'true');
			$use = $this->doc->createElement('use');
			$use->setAttribute('href', '#i-warning');
			$svg->appendChild($use);
			$root->insertBefore($aside, $p);
			$aside->appendChild($svg);
			$aside->appendChild($p);
		}
	}

	/* --- H2: якорі (транслітерація назви) і зміст --- */
	private function headings(DOMElement $root) {
		$toc = array();
		$used = array();

		foreach ($this->all($root, 'h2') as $h) {
			$text = trim(preg_replace('/\s+/u', ' ', $h->textContent));
			$id = trim((string)$h->getAttribute('id'));

			if ($id === '' || isset($used[$id])) {
				$base = self::slug($text) ?: 'section';
				$id = $base;

				for ($n = 2; isset($used[$id]); $n++) {
					$id = $base . '-' . $n;
				}
			}

			$h->setAttribute('id', $id);
			$used[$id] = true;
			$toc[] = array('id' => $id, 'text' => $text);
		}

		return $toc;
	}

	/* ---------------------------------------------------------------- допоміжне */
	public static function slug($text) {
		$map = array('а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'h', 'ґ' => 'g', 'д' => 'd', 'е' => 'e', 'є' => 'ie', 'ж' => 'zh', 'з' => 'z', 'и' => 'y', 'і' => 'i', 'ї' => 'i', 'й' => 'i',
			'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'kh', 'ц' => 'ts', 'ч' => 'ch',
			'ш' => 'sh', 'щ' => 'shch', 'ь' => '', 'ю' => 'iu', 'я' => 'ia', 'ы' => 'y', 'э' => 'e', 'ё' => 'io', 'ъ' => '', "'" => '', '’' => '', 'ʼ' => '');
		$text = strtr(mb_strtolower($text, 'UTF-8'), $map);
		$text = preg_replace('/[^a-z0-9]+/', '-', $text);

		return trim(substr($text, 0, 60), '-');
	}

	private function hasBlocks(DOMElement $el) {
		foreach ($el->childNodes as $child) {
			if ($child instanceof DOMElement && in_array(strtolower($child->nodeName), array('p', 'div', 'section', 'article', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'table',
				'blockquote', 'figure', 'pre', 'hr', 'iframe', 'aside', 'header', 'footer', 'main'))) {
				return true;
			}
		}

		return false;
	}

	private function all(DOMNode $node, $tags) {
		$out = array();

		foreach ((array)$tags as $tag) {
			foreach ($node->getElementsByTagName($tag) as $el) {
				$out[] = $el;
			}
		}

		return $out;
	}

	private function has(DOMElement $node, $tags) {
		foreach ((array)$tags as $tag) {
			if ($node->nodeName == $tag || $node->getElementsByTagName($tag)->length) {
				return true;
			}
		}

		return false;
	}

	// найближчий предок на верхньому рівні статті (абзац, у якому стоїть таблиця чи відео)
	private function block(DOMNode $node) {
		$body = $this->doc->getElementsByTagName('body')->item(0)->firstChild;

		while ($node->parentNode && $node->parentNode !== $body && in_array($node->parentNode->nodeName, array('p', 'span', 'strong', 'em', 'a'))) {
			$node = $node->parentNode;
		}

		return $node;
	}

	private function unwrap(DOMElement $el) {
		$parent = $el->parentNode;

		while ($el->firstChild) {
			$parent->insertBefore($el->firstChild, $el);
		}

		$parent->removeChild($el);
	}

	private function renameTo(DOMElement $el, $tag) {
		$new = $this->doc->createElement($tag);

		foreach (iterator_to_array($el->attributes) as $attr) {
			$new->setAttribute($attr->nodeName, $attr->nodeValue);
		}

		while ($el->firstChild) {
			$new->appendChild($el->firstChild);
		}

		$el->parentNode->replaceChild($new, $el);

		return $new;
	}

	private function blank($text) {
		return trim(str_replace("\xc2\xa0", ' ', (string)$text)) === '';
	}

	private function len($s) {
		return mb_strlen($s, 'UTF-8');
	}

	private function substr($s, $start) {
		return mb_substr($s, $start, null, 'UTF-8');
	}
}
