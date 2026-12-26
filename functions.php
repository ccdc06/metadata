<?php
declare(strict_types=1);
namespace Metadata;

require __DIR__ . '/valnorm.php';

function init() {
	set_time_limit(0);
	ini_set('max_execution_time', 0);
	ini_set('yaml.output_width', -1);

	if (version_compare(PHP_VERSION, '8.2.0') < 0) {
		echo "Use php >= 8.2";
		exit(__LINE__);
	}

	if (!extension_loaded('yaml')) {
		echo "PHP extension 'yaml' is required";
		exit(__LINE__);
	}

	if (!is_dir(__DIR__ . '/temp')) {
		mkdir(__DIR__ . '/temp', 0777, true);
	}
}

class StatusReport {
	public int $total = 0;
	public int $ok = 0;
	public int $bad = 0;
	private array $byError = [];
	private array $byDownloadSource = [];
	private array $byDownloadUrl = [];

	public function push(Spec $spec) {
		if (empty($spec->DownloadSource)) {
			$source = '(Unknown)';
		} else {
			$source = $spec->DownloadSource;
		}

		if (empty($this->byDownloadSource[$source])) {
			$this->byDownloadSource[$source] = 0;
		}
		$this->byDownloadSource[$source]++;

		if (!empty($spec->URL)) {
			foreach ($spec->URL as $source => $val) {
				if (empty($this->byDownloadUrl[$source])) {
					$this->byDownloadUrl[$source] = 0;
				}
				$this->byDownloadUrl[$source]++;
			}
		}
	}

	public function pushOk(Spec $spec) {
		$this->ok++;
	}

	public function pushError(Spec $spec, ValidationErrors $errors) {
		$this->bad++;
		foreach ($errors->errors as $val) {
			if (empty($val->error)) {
				$error = '(unknown error)';
			} else {
				$error = $val->error;
			}

			if (empty($this->byError[$error])) {
				$this->byError[$error] = 0;
			}

			$this->byError[$error]++;
		}
	}

	public function markdown() {
		$out[] = "# Status";
		$out[] = "|Status|Count|";
		$out[] = "|-|-|";
		$out[] = "|[Total](indexes/list.csv)|{$this->total}|";
		$out[] = "|OK|{$this->ok}|";
		$out[] = "|[Errors](indexes/errors.csv)|{$this->bad}|";

		if (!empty($this->byError)) {
			$out[] = "";
			$out[] = "# [Errors](indexes/errors.csv)";
			$out[] = "|Error|Count|";
			$out[] = "|-|-|";
			foreach ($this->byError as $error => $count) {
				$out[] = "|{$error}|{$count}|";
			}
		}

		if (!empty($this->byDownloadSource)) {
			$out[] = "";
			$out[] = "# [Download sources](indexes/downloadSource.csv)";
			$out[] = "|Source|Count|";
			$out[] = "|-|-|";
			foreach ($this->byDownloadSource as $source => $count) {
				$out[] = "|{$source}|{$count}|";
			}
		}

		if (!empty($this->byDownloadUrl)) {
			$out[] = "";
			$out[] = "# [Download URLs](indexes/urlSource.csv)";
			$out[] = "|Source|Count|";
			$out[] = "|-|-|";
			foreach ($this->byDownloadUrl as $source => $count) {
				$out[] = "|{$source}|{$count}|";
			}
		}

		return implode("\n", $out) . "\n";
	}

	public function updateStatusFile() {
		$beginTag = '<!-- [Status] -->';
		$endTag = '<!-- [/Status] -->';

		$mdFn = __DIR__ . '/README.md';

		$md = file_get_contents($mdFn);

		$beginPos = strpos($md, $beginTag);
		$beforeText = substr($md, 0, $beginPos);

		$endPos = strpos($md, $endTag, $beginPos) + strlen($endTag);
		$afterText = substr($md, $endPos);

		$out[] = $beforeText;
		$out[] = $beginTag . "\n";
		$out[] = trim($this->markdown());
		$out[] = "\n" . $endTag;
		$out[] = $afterText;

		return file_put_contents($mdFn, implode("", $out));
	}
}

class Spec {
	public string $Title; // string
	public array $Series; // []string
	public array $Artist; // []string
	public array $Circle; // []string
	public string $Description; // string
	public array $Parody; // []string
	public array $URL; // map[string]string
	public array $AlternativeUrl; // []string
	public string $URLSource; // string
	public array $Tags; // []string
	public array $Publisher; // []string
	public array $Magazine; // []string
	public array $Event; // []string
	public int $Pages; // int
	public int $Released; // int
	public array $Id; // map[string]string
	public string $DownloadSource; // string
	public int $ThumbnailIndex; // int
	public string $ThumbnailName; // string
	public string $Notes; // string
	public array $Files; // []string
	public int $Filesize; // int
	public array $Hashes; // []string
	private string $fileName;

	public static function fromFile(string $fn) : Spec {
		if (!file_exists($fn)) {
			throw new \Exception("Spec {$fn} not found");
		}

		$data = file_get_contents($fn);

		$ret = yamlDecodeIntoClass($data, Spec::class);
		$ret->fileName = $fn;
		return $ret;
	}

	public function yaml() : string {
		return yaml_emit(json_decode(json_encode($this), true));
	}

	public function save() {
		if (empty($this->fileName)) {
			throw new \Exception("This spec was not generated from a file");
		}

		// $this->fix();

		file_put_contents($this->fileName, $this->yaml());
	}

	public function getBaseName() : string {
		if (empty($this->fileName)) {
			throw new \Exception("This spec was not generated from a file");
		}

		return relativeDir($this->fileName);
	}

	public function filename() : string {
		if (empty($this->fileName)) {
			throw new \Exception("This spec was not generated from a file");
		}

		return $this->fileName;
	}

	public function DownloadSourceId() : int|string {
		if (empty($this->DownloadSource)) {
			throw new \Exception("DownloadSource not set");
		}

		if (empty($this->Id[$this->DownloadSource])) {
			throw new \Exception("Id not set for DownloadSource {$this->DownloadSource}");
		}

		return $this->Id[$this->DownloadSource];
	}

	public function DownloadSourceIdNumeric() : int {
		$id = $this->DownloadSourceId();

		if ($this->DownloadSource === 'HentaiNexus') {
			if (str_starts_with($id, '/view/')) {
				$spl = explode('/', $id);

				if (count($spl) === 3) {
					$ret = intval($spl[2]);
					if ($ret === 0) {
						throw new \Exception("Invalid HentaiNexus numeric id");
					}
					return $ret;
				}
			}
		}

		if ($this->DownloadSource === 'Schale') {
			$spl = explode('/', $id);

			if (count($spl) === 2) {
				$ret = intval($spl[0]);
				if ($ret === 0) {
					throw new \Exception("Invalid Schale numeric id");
				}

				return $ret;
			}

			if (count($spl) === 4 && $spl[1] === 'g') {
				$ret = intval($spl[2]);
				if ($ret === 0) {
					throw new \Exception("Invalid Schale numeric id");
				}

				return $ret;
			}
		}

		if ($this->DownloadSource === 'J18FreeReader') {
			$ret = intval($id);
			if ($ret === 0) {
				throw new \Exception("Invalid J18FreeReader numeric id");
			}

			return $ret;
		}

		throw new \Exception("Invalid Id {$this->DownloadSource}: {$id}");
	}

	public function getBaseNameCbz() : string {
		$bn = $this->getBaseName();

		$pi = pathinfo($bn);
		if ($pi['extension'] !== 'yaml') {
			throw new \Exception("Unknown file {$bn}");
		}
		return mb_substr($bn, 0, -5) . '.cbz';
	}

	public function expectedCollection() : string {
		if (empty($this->DownloadSource)) {
			throw new \Exception("DownloadSource empty");
		}

		if ($this->DownloadSource === 'Schale') {
			$id = $this->DownloadSourceIdNumeric();

			if ($id > 23000) {
				return "schale.network_23001-99000";
			}

			$r = intval(floor($id / 1000) * 1000);

			if ($id === $r) {
				$r -= 1000;
			}

			$from = $r + 1;
			$to = $r + 1000;

			if ($id <= 14000) {
				return "anchira.to_{$from}-{$to}";
			}
			return "koharu.to_{$from}-{$to}";
		}

		if ($this->DownloadSource == 'HentaiNexus') {
			$id = $this->DownloadSourceIdNumeric();

			if ($id <= 17000) {
				$from = 1;
				$to = 17000;
			} else {
				$r = intval(floor($id / 1000) * 1000);

				if ($id === $r) {
					$r -= 1000;
				}

				$from = $r + 1;
				$to = $r + 1000;
			}

			return "hentainexus.com_{$from}-{$to}";
		}

		if ($this->DownloadSource == 'J18FreeReader') {
			return "doujin.io_free_reader";
		}

		throw new \Exception("No collection rule for DownloadSource {$this->DownloadSource}");
	}

	public function currentCollection() : string {
		return basename(dirname($this->fileName));
	}

	public function checkCollection() {
		$expected = $this->expectedCollection();
		$current = $this->currentCollection();

		if ($current !== $expected) {
			throw new \Exception("Wrong collection. Expected: '{$expected}', Current: {$current}");
		}
	}

	public function fix() {
		$this->fixEmptyValues();
		$this->fixTitleFilenameCharacters();
		$this->fixTags();
		$this->fixArtist();
		$this->fixCircle();
		$this->fixHashes();
		$this->fixEmptyThumbnail();
		$this->fixId();
		$this->fixUrl();
		$this->fixAutoSeries();
	}

	public function validate() {
		$errors = new ValidationErrors();

		$this->validateTypes($errors);
		$this->validateRequired($errors);
		$this->validateIdSource($errors);
		$this->validateDownloadSource($errors);
		$this->validateUrlSource($errors);
		$this->validateTags($errors);
		$this->validateFiles($errors);
		$this->validateThumbnails($errors);

		return $errors;
	}

	public function fixEmptyValues() {
		foreach ($this as $key => $val) {
			if (is_array($val) && empty($val)) {
				unset($this->{$key});
			}

			if (is_string($val) && empty($val)) {
				unset($this->{$key});
			}
		}
	}

	public function fixTitleFilenameCharacters() {
		if (empty($this->Title)) {
			return;
		}

		$this->Title = str_replace([
			'꞉',
			// '’',
		], [
			':',
			// '\'',
		], $this->Title);
	}

	public function fixArtist() {
		if (empty($this->Artist)) {
			return;
		}

		$this->Artist = ValNorm::normalizeArtists($this->Artist);
	}

	public function fixCircle() {
		if (empty($this->Circle)) {
			return;
		}

		$this->Circle = ValNorm::normalizeCircles($this->Circle);
	}

	public function fixHashes() {
		if (empty($this->Hashes)) {
			return;
		}

		ksort($this->Hashes);
	}

	public function fixTags() {
		if (empty($this->Tags)) {
			unset($this->Tags);
			return;
		}

		foreach ($this->Tags as &$tag) {
			foreach ([' ♂', ' ♀'] as $suffix) {
				if (str_ends_with($tag, $suffix)) {
					$tag = substr($tag, 0, -strlen($suffix));
				}
			}
		}
		unset($tag);

		$this->Tags = array_filter($this->Tags, function ($tag) {
			return !in_array($tag, array(
				'Irodori Aqua',
				'Summer-Sale',
			));
		});

		$this->Tags = ValNorm::normalizeTags($this->Tags);
	}

	public function fixEmptyThumbnail() {
		if (empty($this->Files)) {
			return;
		}

		if (!empty($this->ThumbnailName) && isset($this->ThumbnailIndex)) {
			if (!in_array($this->ThumbnailName, $this->Files)) {
				$this->ThumbnailName = $this->Files[$this->ThumbnailIndex] ?? $this->Files[0];
			}
		}

		if (empty($this->ThumbnailName)) {
			$this->ThumbnailName = $this->Files[0];
		}

		if (!isset($this->ThumbnailIndex)) {
			$this->ThumbnailIndex = 0;
		}
	}

	public function fixId() {
		if (empty($this->Id)) {
			return;
		}

		$matches = null;

		foreach ($this->Id as $source => &$id) {
			if ($source === 'Schale') {
				if (str_starts_with($id, '/g/')) {
					continue;
				}

				if (preg_match('#^(\d+)/([a-z0-9]+)$#im', $id)) {
					$id = "/g/{$id}";
					continue;
				}

				throw new \Exception("Not implemented");
			}

			if ($source === 'HentaiNexus') {
				if (str_starts_with($id, '/view/')) {
					continue;
				}

				throw new \Exception("Not implemented");
			}
		}
	}

	public function fixAutoSeries() {
		if (!empty($this->Series)) {
			return;
		}

		if (empty($GLOBALS['auto_series'])) {
			$GLOBALS['auto_series'] = require __DIR__ . '/arrays/autoSeriesMap.php';
		}

		foreach ($GLOBALS['auto_series'] as $series) {
			$seriesTitle = $series['title'];
			$conditions = $series['conditions'];

			$specMatch = true;
			foreach ($conditions as $field => $rules) {
				if (empty($this->$field)) {
					continue;
				}

				if (!is_array($this->$field)) {
					$fieldValues = [$this->$field];
				} else {
					$fieldValues = $this->$field;
				}

				foreach ($fieldValues as $fieldValue) {
					foreach ($rules as list($ruleType, $ruleValue)) {
						switch($ruleType) {
							case 'prefix':
								// if (!str_starts_with($fieldValue, $ruleValue)) {
								// 	$specMatch = false;
								// 	break 4;
								// }
								// break;

							case 'iprefix':
								if (stripos($fieldValue, $ruleValue) !== 0) {
									$specMatch = false;
									break 4;
								}
								break;

							case 'suffix':
								if (!str_ends_with($fieldValue, $ruleValue)) {
									$specMatch = false;
									break 4;
								}
								break;

							case 'match':
								if (strcasecmp($fieldValue, $ruleValue) !== 0) {
									$specMatch = false;
									break 4;
								}
								break;

							case 'contains':
								// if (!str_contains($fieldValue, $ruleValue)) {
								// 	$specMatch = false;
								// 	break 4;
								// }
								// break;

							case 'icontains':
								if (stripos($fieldValue, $ruleValue) === false) {
									$specMatch = false;
									break 4;
								}
								break;


							default:
								throw new \Exception("unknown rule type {$ruleType}");
						}
					}
				}
			}

			if ($specMatch) {
				$this->Series[] = $seriesTitle;
				break;
			}
		}

		if (!empty($this->Series)) {
			$this->Series = array_unique($this->Series);
		}
	}

	public function fixUrl() {
		if (empty($this->URL)) {
			return;
		}

		foreach ($this->URL as $source => &$url) {
			$pu = parse_url($url);

			if ($pu['scheme'] !== 'https') {
				die("scheme != https: {$url}");
			}

			if ($source === 'Fakku') {
				if ($pu['host'] === 'fakku.net') {
					$url = str_replace('https://fakku.net/', 'https://www.fakku.net/', $url);
					$pu = parse_url($url);
				}

				if ($pu['host'] !== 'www.fakku.net') {
					die("host != www.fakku.net: {$url}");
				}
			}

			if ($source === 'Irodori') {
				if ($pu['host'] !== 'irodoricomics.com') {
					die("host != irodoricomics.com: {$url}");
				}
			}

			if ($source === 'DLsite') {
				if (!preg_match('~^(?:www\.)?dlsite\.com$~', $pu['host'])) {
					die("host != www.dlsite.com: {$url}");
				}

				// https://www.dlsite.com/{floor}/work/=/product_id/{ID}.html
				if (!preg_match('~^/([a-z]+?)(?:-touch)?/(?:work|announce)/=/product_id/([A-Z]{2}\d+)(?:\.html)?(?:/|$)~', $pu['path'], $m)) {
					die("invalid DLsite url: {$url}");
				}

				$url = "https://www.dlsite.com/{$m[1]}/work/=/product_id/{$m[2]}.html";
				continue;
			}

			if (!empty($pu['query'])) {
				$url = str_replace("?{$pu['query']}", "", $url);
			}
		}

		if (count($this->URL) === 1 && empty($this->URLSource)) {
			$this->URLSource = array_key_first($this->URL);
		}

		ksort($this->URL);
	}

	public function updateFiles(string $fn) {
		$zip = new \ZipArchive();
		$res = $zip->open($fn);
		if ($res !== true) {
			throw new \Exception("Can't open {$fn} (ZipArchive error {$res})");
		}

		$this->Files = [];
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$f = $zip->getNameIndex($i);
			if (str_ends_with($f, '/')) {
				continue;
			}

			$ext = pathinfo($f, PATHINFO_EXTENSION);
			if ($ext === 'txt' || $ext === 'yaml' || $ext === 'xml') {
				continue;
			}

			$this->Files[] = $f;
		}
		$zip->close();
	}

	public function validateTypes(ValidationErrors $errors) {
		foreach ($this as $key => $val) {
			$err = null;

			switch ($key) {
				case 'Artist': // []string
				case 'Series': // []string
				case 'Circle': // []string
				case 'Magazine': // []string
				case 'Parody': // []string
				case 'Tags': // []string
				case 'Publisher': // []string
				case 'Event': // []string
				case 'Files': // []string
				case 'AlternativeUrl': // []string
					$err = validateArrayString($val);
					break;

				case 'Title': // string
				case 'Description': // string
				case 'ThumbnailName': // string
				case 'DownloadSource': // string
				case 'URLSource': // string
				case 'Notes': // string
					if (!is_string($val)) {
						$err = "Not a string";
					}
					break;

				case 'ThumbnailIndex': // int
				case 'Pages': // int
				case 'Released': // int
				case 'Filesize': // int
					if (!is_int($val)) {
						$err = "Not an int";
					}
					break;

				case 'URL': // map[string]string
				case 'Id': // map[string]int
				case 'Hashes': // []string
					$err = validateMapStringString($val);
					break;

				case 'fileName':
					break;

				default:
					$err = "Unknown field";
			}

			if ($err !== null) {
				$errors->push($key, $val, $err);
			}
		}
	}

	public static $requiredFeilds = [
		'Artist',
		'Files',
		'Title',
		'URL',
	];

	public function validateRequired(ValidationErrors $errors) {
		foreach (self::$requiredFeilds as $key) {
			if (empty($this->{$key})) {
				$errors->push($key, null, "Empty {$key} field");
			}
		}
	}

	public function validateIdSource(ValidationErrors $errors) {
		if (empty($this->Id)) {
			return;
		}

		foreach ($this->Id as $idKey => $idVal) {
			if (!in_array($idKey, ValNorm::$downloadSources)) {
				$errors->push("Id.{$idKey}", $idKey, "Unknown id source");
			}
		}
	}

	public function validateDownloadSource(ValidationErrors $errors) {
		if (empty($this->DownloadSource)) {
			return;
		}

		if (!in_array($this->DownloadSource, ValNorm::$downloadSources)) {
			$errors->push("DownloadSource", $this->DownloadSource, "Unknown download source");
		}
	}

	public function validateUrlSource(ValidationErrors $errors) {
		if (empty($this->URL)) {
			return;
		}

		foreach ($this->URL as $idKey => $idVal) {
			if (!in_array($idKey, ValNorm::$urlSources)) {
				$errors->push("URL.{$idKey}", $idKey, "Unknown URL source");
			}
		}

		if (empty($this->URLSource)) {
			$errors->push("URLSource", null, "Empty URL source");
		} elseif (!in_array($this->URLSource, ValNorm::$urlSources)) {
			$errors->push("URLSource", null, "Unknown URL source");
		}
	}

	public function validateTags(ValidationErrors $errors) {
		if (empty($this->Tags)) {
			return;
		}

		foreach ($this->Tags as $tag) {
			if (!is_string($tag)) {
				$errors->push("Tags", $tag, "Tag isn't a string");
				continue;
			}

			if (!ValNorm::validateTag($tag)) {
				$errors->push("Tags", $tag, "Wrong tag case");
			}
		}
	}

	public function validateFiles(ValidationErrors $errors) {
		if (empty($this->Files)) {
			$errors->push("Files", null, "Empty list of files");
			return;
		}
	}

	public function validateThumbnails(ValidationErrors $errors) {
		if (empty($this->Files)) {
			return;
		}

		if (empty($this->ThumbnailName)) {
			$errors->push("ThumbnailName", null, "Empty thumbnail name");
		} elseif (!in_array($this->ThumbnailName, $this->Files)) {
			$errors->push("ThumbnailName", $this->ThumbnailName, "Thumbnail name not found in Files");
		}

		if (!isset($this->ThumbnailIndex)) {
			$errors->push("ThumbnailIndex", null, "Empty thumbnail index");
		} elseif (!isset($this->Files[$this->ThumbnailIndex])) {
			$errors->push("ThumbnailIndex", $this->ThumbnailIndex, "Thumbnail index not found in Files");
		}
	}
}


function yamlDecodeIntoClass($data, $class) {
	$ret = new $class;

	$yaml = yaml_parse($data);

	foreach ($yaml as $key => $val) {
		if (property_exists($ret, $key)) {
			$ret->{$key} = $val;
		}
	}

	return $ret;
}

function fixSlashes($str) {
	return str_replace(['\\', '/'], '/', $str);
}

function baseDir() {
	return fixSlashes(__DIR__);
}

function replacementsFn() {
	return __DIR__ . '/indexes/replacements.csv';
}

function relativeDir($path) {
	return ltrim(str_replace(baseDir(), '', $path), '/');
}

function parseMid(string $mid) : array {
	$spl = explode('/', $mid, 2);
	if (count($spl) !== 2) {
		throw new \Exception('Invalid mid');
	}
	$spl[1] = '/' . $spl[1];
	return $spl;
}

function fullParseMid(string $mid) : array {
	list($source, $id) = parseMid($mid);

	if ($source === 'HentaiNexus') {
		$exp = explode('/', $mid);
		if (count($exp) !== 3) {
			throw new \Exception("bad Nexus count {$mid}");
		}
		$nid = intval($exp[2]);
	} elseif ($source === 'Schale') {
		$exp = explode('/', $mid);
		if (count($exp) !== 4) {
			throw new \Exception("bad Schale count {$mid}");
		}
		$nid = intval($exp[2]);
	}

	if (empty($nid)) {
		throw new \Exception("bad nid {$mid}");
	}
	return [$source, $id, $nid];
}

function readCsv(string $fn) : \Generator {
	$h = fopen($fn, 'r');
	if ($h === false) {
		throw new \Exception("Could not open {$fn}");
	}
	try {
		while (($row = fgetcsv($h, null, ',', '"', '\\')) !== false) {
			yield $row;
		}
	} finally {
		fclose($h);
	}
}

/**
 * @return resource
 */
function openCsvWriter(string $fn, string $mode = 'w') {
	$h = fopen($fn, $mode);
	if ($h === false) {
		throw new \Exception("Could not open {$fn}");
	}
	return $h;
}

/**
 * @param resource $h
 */
function writeCsv($h, array $row) : void {
	fputcsv($h, $row, ',', '"', '\\');
}

function listCollections() {
	$ret = [];
	foreach (readCsv(__DIR__ . '/indexes/collections.csv') as $val) {
		if (!empty($val[0])) {
			$ret[] = $val[0];
		}
	}
	return $ret;
}

function listFiles() {
	$collections = listCollections();

	$files = [];
	foreach ($collections as $collection) {
		$files = array_merge($files, glob(baseDir() . "/{$collection}/*.yaml"));
	}

	natcasesort($files);

	return $files;
}

function streamSpecs(bool $reverse = false, bool $random = false) {
	$collections = listCollections();
	natcasesort($collections);
	if ($reverse) {
		$collections = array_reverse($collections);
	}

	if ($random) {
		shuffle($collections);
	}

	foreach ($collections as $collection) {
		$files = glob(baseDir() . "/{$collection}/*.yaml");
		natcasesort($files);
		if ($reverse) {
			$files = array_reverse($files);
		}

		if ($random) {
			shuffle($files);
		}

		foreach ($files as $file) {
			yield Spec::fromFile($file);
		}
	}
}

function validateArrayString($var) {
	if (!is_array($var)) {
		return "Not an array";
	}

	if ($var !== array_values($var)) {
		return "Not a sequentially indexed array";
	}

	foreach ($var as $key => $val) {
		if (!is_string($val)) {
			return "One or more values of the array aren't string";
		}
	}
}

function validateMapStringString($var) {
	if (!is_array($var)) {
		return "Not a map";
	}

	foreach ($var as $key => $val) {
		if (!is_string($key)) {
			return "One or more keys of the map aren't string";
		}

		if (!is_string($val)) {
			return "One or more values of the map aren't string";
		}
	}
}

function validateMapStringInt($var) {
	if (!is_array($var)) {
		return "Not a map";
	}

	foreach ($var as $key => $val) {
		if (!is_string($key)) {
			return "One or more keys of the map aren't string";
		}

		if (!is_int($val)) {
			return "One or more values of the map aren't int";
		}
	}
}

function h($str) {
	return htmlspecialchars($str);
}
