<?php
/**
 * Tiarecolor — мінімальний XLSX без сторонніх бібліотек (лише ZipArchive + SimpleXML, є на будь-якому хостингу з PHP).
 *   TiarecolorXlsx::write($file, $title, $rows, $widths) — перший рядок — заголовки (жирні, закріплені), числа — числами
 *   TiarecolorXlsx::read($file)                         — перший аркуш як масив рядків (рядки — масиви рядків-значень);
 *                                                         картинка в клітинці або поверх неї — значення «tcpic:…»
 *   TiarecolorXlsx::picture($value)                     — вміст такої картинки
 *   TiarecolorXlsx::readCsv($file)                      — CSV (кома / крапка з комою, UTF-8 або Windows-1251)
 */
class TiarecolorXlsx {
	const PICTURE = 'tcpic:';

	private static $source = '';   // файл, який прочитано останнім: з нього беруться картинки

	public static function available() {
		return class_exists('ZipArchive');
	}

	/* ---------- Запис ---------- */
	public static function write($file, $title, $rows, $widths = array(), $numeric = array()) {
		$zip = new ZipArchive();

		if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
			throw new Exception('Не вдалося створити файл XLSX.');
		}

		$title = self::xml(utf8_substr(preg_replace('/[\\\\\/?*\[\]:]/u', ' ', $title), 0, 31));

		$zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
			. '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
			. '<Default Extension="xml" ContentType="application/xml"/>'
			. '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
			. '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
			. '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
			. '</Types>');
		$zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
			. '</Relationships>');
		$zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
			. '<sheets><sheet name="' . $title . '" sheetId="1" r:id="rId1"/></sheets></workbook>');
		$zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
			. '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
			. '</Relationships>');
		// стилі: 0 — звичайний, 1 — заголовок (жирний, сірий фон), 2 — текст з переносом
		$zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
			. '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
			. '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
			. '<fill><patternFill patternType="solid"><fgColor rgb="FFF0E6E4"/><bgColor indexed="64"/></patternFill></fill></fills>'
			. '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
			. '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
			. '<cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
			. '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
			. '<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs>'
			. '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
			. '</styleSheet>');

		$xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
			. '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';

		if ($widths) {
			$xml .= '<cols>';

			foreach (array_values($widths) as $i => $width) {
				$xml .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . (float)$width . '" customWidth="1"/>';
			}

			$xml .= '</cols>';
		}

		$xml .= '<sheetData>';

		foreach (array_values($rows) as $r => $row) {
			$xml .= '<row r="' . ($r + 1) . '">';

			foreach (array_values($row) as $c => $value) {
				$ref = self::column($c) . ($r + 1);
				$style = $r == 0 ? ' s="1"' : '';

				if ($value === null || $value === '') {
					if ($r == 0) {
						$xml .= '<c r="' . $ref . '"' . $style . '/>';
					}

					continue;
				}

				if ($r > 0 && in_array($c, $numeric, true) && is_numeric($value)) {
					$xml .= '<c r="' . $ref . '"><v>' . (0 + $value) . '</v></c>';
				} else {
					$xml .= '<c r="' . $ref . '" t="inlineStr"' . $style . '><is><t xml:space="preserve">' . self::xml((string)$value) . '</t></is></c>';
				}
			}

			$xml .= '</row>';
		}

		$xml .= '</sheetData>';

		if (count($rows) > 1) {
			$xml .= '<autoFilter ref="A1:' . self::column(max(0, count(reset($rows)) - 1)) . count($rows) . '"/>';
		}

		$xml .= '</worksheet>';

		$zip->addFromString('xl/worksheets/sheet1.xml', $xml);
		$zip->close();
	}

	/* ---------- Читання ---------- */
	public static function read($file) {
		$zip = new ZipArchive();

		if ($zip->open($file) !== true) {
			throw new Exception('Файл не схожий на XLSX. Збережіть таблицю як «Книга Excel (*.xlsx)» або CSV.');
		}

		$shared = array();
		$xml = $zip->getFromName('xl/sharedStrings.xml');

		if ($xml !== false) {
			$doc = self::load($xml);

			foreach ($doc->si as $si) {
				$shared[] = self::text($si);
			}
		}

		// перший аркуш — за workbook.xml і його зв'язками (назви файлів у різних програм різні)
		$path = 'xl/worksheets/sheet1.xml';
		$workbook = $zip->getFromName('xl/workbook.xml');
		$rels = $zip->getFromName('xl/_rels/workbook.xml.rels');

		if ($workbook !== false && $rels !== false) {
			$wb = self::load($workbook);
			$rid = '';

			if (isset($wb->sheets->sheet[0])) {
				$attrs = $wb->sheets->sheet[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
				$rid = (string)$attrs['id'];
			}

			foreach (self::load($rels)->Relationship as $rel) {
				if ((string)$rel['Id'] === $rid) {
					$target = (string)$rel['Target'];
					$path = strpos($target, '/') === 0 ? ltrim($target, '/') : 'xl/' . $target;
				}
			}
		}

		$xml = $zip->getFromName($path);

		if ($xml === false) {
			$zip->close();

			throw new Exception('У файлі немає аркуша з даними.');
		}

		self::$source = $file;
		$inside = self::cellPictures($zip);
		$over = self::anchoredPictures($zip, $path);
		$zip->close();

		$sheet = self::load($xml);
		$rows = array();

		foreach ($sheet->sheetData->row as $row) {
			$index = isset($row['r']) ? (int)$row['r'] - 1 : count($rows);
			$cells = array();
			$next = 0;

			foreach ($row->c as $cell) {
				$col = isset($cell['r']) ? self::index(preg_replace('/\d+/', '', (string)$cell['r'])) : $next;
				$next = $col + 1;
				$type = (string)$cell['t'];

				if ($type == 's') {
					$value = isset($shared[(int)$cell->v]) ? $shared[(int)$cell->v] : '';
				} elseif ($type == 'inlineStr') {
					$value = self::text($cell->is);
				} elseif ($type == 'b') {
					$value = (string)$cell->v === '1' ? '1' : '0';
				} else {
					$value = (string)$cell->v;

					// числа з Excel: 420 → «420», 0.1+0.2-подібні хвости прибираємо
					if ($type !== 'str' && is_numeric($value) && strpos($value, '.') !== false) {
						$value = rtrim(rtrim(sprintf('%.6F', (float)$value), '0'), '.');
					}
				}

				// картинка, вставлена в клітинку: Excel зберігає її як «#VALUE!» з номером картинки
				if (isset($cell['vm'], $inside[(int)$cell['vm']])) {
					$value = self::PICTURE . $inside[(int)$cell['vm']];
				} elseif ($type == 'e') {
					$value = '';
				}

				$cells[$col] = $value;
			}

			// картинки поверх клітинок цього рядка
			foreach (isset($over[$index]) ? $over[$index] : array() as $col => $picture) {
				if (!isset($cells[$col]) || trim($cells[$col]) === '') {
					$cells[$col] = self::PICTURE . $picture;
				}
			}

			if ($cells) {
				$line = array_fill(0, max(array_keys($cells)) + 1, '');

				foreach ($cells as $col => $value) {
					$line[$col] = $value;
				}

				$rows[$index] = $line;
			}
		}

		ksort($rows);

		return $rows;   // ключ — номер рядка в Excel мінус 1 (порожні рядки пропущені, нумерація збережена)
	}

	public static function isPicture($value) {
		return strpos((string)$value, self::PICTURE) === 0;
	}

	/** Вміст картинки з клітинки; '' — немає */
	public static function picture($value) {
		$zip = new ZipArchive();

		if (!self::isPicture($value) || self::$source === '' || $zip->open(self::$source) !== true) {
			return '';
		}

		$content = $zip->getFromName(substr($value, strlen(self::PICTURE)));
		$zip->close();

		return $content === false ? '' : $content;
	}

	/* Картинки в клітинках («Розмістити в клітинці»): номер vm → файл у xl/media */
	private static function cellPictures($zip) {
		$metadata = $zip->getFromName('xl/metadata.xml');
		$values = $zip->getFromName('xl/richData/rdrichvalue.xml');
		$rels = $zip->getFromName('xl/richData/richValueRel.xml');
		$targets = self::relations($zip, 'xl/richData/_rels/richValueRel.xml.rels', 'xl/richData/');

		if ($metadata === false || $values === false || $rels === false || !$targets) {
			return array();
		}

		// зв'язок → файл
		$files = array();

		if (preg_match_all('/<rel\b[^>]*?r:id="([^"]+)"/', $rels, $m)) {
			foreach ($m[1] as $id) {
				$files[] = isset($targets[$id]) ? $targets[$id] : '';
			}
		}

		// «багате значення» → номер зв'язку (перше <v>)
		$rich = array();

		foreach (self::load($values)->rv as $rv) {
			$rich[] = isset($rv->v[0]) ? (int)$rv->v[0] : -1;
		}

		// vm (з 1) → «багате значення»
		$doc = self::load($metadata);
		$future = array();

		if (preg_match('/<futureMetadata\b.*?<\/futureMetadata>/s', $metadata, $part) && preg_match_all('/<(?:\w+:)?rvb\b[^>]*?\bi="(\d+)"/', $part[0], $m)) {
			$future = array_map('intval', $m[1]);
		}

		$out = array();
		$n = 0;

		if (isset($doc->valueMetadata->bk)) {
			foreach ($doc->valueMetadata->bk as $bk) {
				$n++;
				$v = isset($bk->rc[0]) ? (int)$bk->rc[0]['v'] : -1;
				$i = isset($future[$v]) ? $future[$v] : $v;
				$rel = isset($rich[$i]) ? $rich[$i] : -1;

				if (!empty($files[$rel])) {
					$out[$n] = $files[$rel];
				}
			}
		}

		return $out;
	}

	/* Картинки поверх аркуша: рядок → колонка → файл (за лівим верхнім кутом) */
	private static function anchoredPictures($zip, $sheet) {
		$out = array();

		foreach (self::relations($zip, dirname($sheet) . '/_rels/' . basename($sheet) . '.rels', dirname($sheet) . '/') as $drawing) {
			if (strpos($drawing, 'drawing') === false || substr($drawing, -4) !== '.xml') {
				continue;
			}

			$xml = $zip->getFromName($drawing);
			$images = self::relations($zip, dirname($drawing) . '/_rels/' . basename($drawing) . '.rels', dirname($drawing) . '/');

			if ($xml === false || !preg_match_all('/<(?:\w+:)?(?:twoCellAnchor|oneCellAnchor)\b.*?<\/(?:\w+:)?(?:twoCellAnchor|oneCellAnchor)>/s', $xml, $anchors)) {
				continue;
			}

			foreach ($anchors[0] as $anchor) {
				if (preg_match('/<(?:\w+:)?from>.*?<(?:\w+:)?col>(\d+)<.*?<(?:\w+:)?row>(\d+)</s', $anchor, $at) && preg_match('/r:embed="([^"]+)"/', $anchor, $id) && !empty($images[$id[1]]) && !isset($out[(int)$at[2]][(int)$at[1]])) {
					$out[(int)$at[2]][(int)$at[1]] = $images[$id[1]];
				}
			}
		}

		return $out;
	}

	/* Файл зв'язків: Id → шлях у архіві */
	private static function relations($zip, $path, $base) {
		$out = array();
		$xml = $zip->getFromName($path);

		if ($xml === false) {
			return $out;
		}

		foreach (self::load($xml)->Relationship as $rel) {
			$target = (string)$rel['Target'];

			if ((string)$rel['TargetMode'] === 'External' || $target === '') {
				continue;
			}

			$parts = array();

			foreach (explode('/', $target[0] === '/' ? ltrim($target, '/') : $base . $target) as $part) {
				if ($part === '..') {
					array_pop($parts);
				} elseif ($part !== '' && $part !== '.') {
					$parts[] = $part;
				}
			}

			$out[(string)$rel['Id']] = implode('/', $parts);
		}

		return $out;
	}

	public static function readCsv($file) {
		$content = file_get_contents($file);

		if ($content === false) {
			throw new Exception('Не вдалося прочитати файл.');
		}

		$content = preg_replace('/^\xEF\xBB\xBF/', '', $content);

		if (!preg_match('//u', $content) && function_exists('iconv')) {
			$content = iconv('windows-1251', 'UTF-8//IGNORE', $content);
		}

		$first = strtok($content, "\n");
		$delimiter = substr_count($first, ';') >= substr_count($first, ',') ? ';' : ',';
		$handle = fopen('php://temp', 'r+');
		fwrite($handle, $content);
		rewind($handle);
		$rows = array();

		while (($row = fgetcsv($handle, 0, $delimiter, '"', '\\')) !== false) {
			if ($row !== array(null)) {
				$rows[] = $row;
			}
		}

		fclose($handle);

		return $rows;
	}

	/* ---------- Допоміжне ---------- */
	private static function load($xml) {
		$previous = libxml_use_internal_errors(true);
		$doc = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
		libxml_use_internal_errors($previous);

		if ($doc === false) {
			throw new Exception('Файл XLSX пошкоджений.');
		}

		return $doc;
	}

	// текст комірки: <t> або «форматований» текст із кількох <r><t>
	private static function text($node) {
		if (isset($node->t)) {
			return (string)$node->t;
		}

		$out = '';

		// порожня клітинка-рядок без вмісту (так зберігають деякі програми)
		if (!isset($node->r)) {
			return $out;
		}

		foreach ($node->r as $run) {
			$out .= (string)$run->t;
		}

		return $out;
	}

	private static function xml($value) {
		// керівні символи XLSX не допускає (окрім табуляції й переносу рядка)
		$value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value);

		return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
	}

	public static function column($index) {
		$name = '';

		for ($n = $index + 1; $n > 0; $n = (int)(($n - 1) / 26)) {
			$name = chr(65 + ($n - 1) % 26) . $name;
		}

		return $name;
	}

	private static function index($letters) {
		$n = 0;

		foreach (str_split(strtoupper($letters)) as $ch) {
			$n = $n * 26 + (ord($ch) - 64);
		}

		return max(0, $n - 1);
	}
}
