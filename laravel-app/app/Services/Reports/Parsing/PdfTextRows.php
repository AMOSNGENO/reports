<?php

namespace App\Services\Reports\Parsing;

use Smalot\PdfParser\Document;

final class PdfTextRows
{
    /** @return array<int, array{y:float, cells:array<int, array{x:float,text:string}>}> */
    public static function fromDocument(Document $document): array
    {
        $rows = [];
        foreach ($document->getPages() as $pageNumber => $page) {
            $clusters = [];
            foreach ($page->getDataTm() as $item) {
                if (!isset($item[0][4], $item[0][5], $item[1])) continue;
                $text = trim((string) $item[1]);
                if ($text === '') continue;
                $x = (float) $item[0][4];
                $y = (float) $item[0][5];
                $nearest = null;
                $nearestDistance = 1.35;
                foreach ($clusters as $key => $cluster) {
                    $distance = abs($cluster['y'] - $y);
                    if ($distance < $nearestDistance) { $nearest = $key; $nearestDistance = $distance; }
                }
                if ($nearest === null) {
                    $nearest = count($clusters);
                    $clusters[$nearest] = ['y' => $y, 'cells' => [], 'page' => $pageNumber + 1];
                }
                $clusters[$nearest]['cells'][] = ['x' => $x, 'text' => $text];
                $clusters[$nearest]['y'] = ($clusters[$nearest]['y'] + $y) / 2;
            }
            foreach ($clusters as $row) {
                usort($row['cells'], fn ($a, $b) => $a['x'] <=> $b['x']);
                $rows[] = $row;
            }
        }
        usort($rows, fn ($a, $b) => $b['page'] <=> $a['page'] ?: $b['y'] <=> $a['y']);
        return $rows;
    }

    public static function number(string $value): ?float
    {
        $value = trim(str_replace([',', 'KSh', 'KES', ' '], '', $value));
        if ($value === '' || !preg_match('/^-?\d+(?:\.\d+)?$/', $value)) return null;
        return (float) $value;
    }
}
