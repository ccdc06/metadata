<?php
namespace Metadata;
require __DIR__ . '/functions.php';
init();

$opt = getopt('u', ['update']);
$updateStatus = isset($opt['update']) || isset($opt['u']);

if ($updateStatus) {
	$listIndex = openCsvWriter(__DIR__ . '/indexes/list.csv');
	writeCsv($listIndex, ['file', 'gallery']);

	$byErrorIndex = openCsvWriter(__DIR__ . '/indexes/errors.csv');
	writeCsv($byErrorIndex, ['error', 'file']);

	$byDownloadSourceIndex = openCsvWriter(__DIR__ . '/indexes/downloadSource.csv');
	writeCsv($byDownloadSourceIndex, ['source', 'id', 'file']);

	$byUrlSourceIndex = openCsvWriter(__DIR__ . '/indexes/urlSource.csv');
	writeCsv($byUrlSourceIndex, ['source', 'url', 'file']);

	$byTitleIndex = openCsvWriter(__DIR__ . '/indexes/title.csv');
	writeCsv($byTitleIndex, ['title', 'file']);

	$bySeriesIndex = openCsvWriter(__DIR__ . '/indexes/series.csv');
	writeCsv($bySeriesIndex, ['title', 'file']);

	$byTagIndex = openCsvWriter(__DIR__ . '/indexes/tags.csv');
	writeCsv($byTagIndex, ['tag', 'count']);
	$byTagArray = [];

	$notesIndex = openCsvWriter(__DIR__ . '/indexes/notes.csv');
	writeCsv($notesIndex, ['notes', 'file']);
	$notesArray = [];
}

$files = listFiles();
$status = new StatusReport();
$status->total = count($files);

$first = true;
foreach ($files as $yamlFn) {
	$spec = Spec::fromFile($yamlFn);
	$baseName = $spec->getBaseName();
	$title = $spec->Title;

	if ($updateStatus) {
		$baseNameCbz = $spec->getBaseNameCbz();
		$downloadSource = $spec->DownloadSource;
		$downloadSourceId = $spec->DownloadSourceId();
		writeCsv($listIndex, [$baseName, $baseNameCbz]);
		writeCsv($byDownloadSourceIndex, [$downloadSource, $downloadSourceId, $baseName]);

		if (!empty($spec->URL)) {
			foreach ($spec->URL as $source => $url) {
				writeCsv($byUrlSourceIndex, [$source, $url, $baseName]);
			}
		}

		if (!empty($spec->Series)) {
			foreach ($spec->Series as $series) {
				writeCsv($bySeriesIndex, [$series, $baseName]);
			}
		}

		if (!empty($spec->Notes)) {
			writeCsv($notesIndex, [$spec->Notes, $baseName]);
		}

		writeCsv($byTitleIndex, [$title, $baseName]);

		if (!empty($spec->Tags)) {
			foreach ($spec->Tags as $tag) {
				if (empty($byTagArray[$tag])) {
					$byTagArray[$tag] = 0;
				}
				$byTagArray[$tag]++;
			}
		}
	}

	$errors = $spec->validate();

	$status->push($spec);
	if ($errors->empty()) {
		$status->pushOk($spec);
	} else {
		$status->pushError($spec, $errors);
		if ($first) {
			echo "Key\tError\tFilename\n";
			$first = false;
		}
		echo $errors->tsv($baseName);
		if ($updateStatus) {
			foreach ($errors->errors as $error) {
				writeCsv($byErrorIndex, [$error->error, $baseName]);
			}
		}
	}
}

if ($updateStatus) {
	uksort($byTagArray, 'strnatcasecmp');
	foreach ($byTagArray as $tag => $count) {
		writeCsv($byTagIndex, [$tag, strval($count)]);
	}

	$status->updateStatusFile();
}
