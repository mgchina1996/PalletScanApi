<?php

namespace App\Http\Controllers;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StockSnapshotExportController extends Controller
{
    private const COLUMNS = [
        'merchant_id' => 'MerchantID',
        'tpin' => 'TPIN',
        'sku' => 'SKU',
        'approval' => 'Approval',
        'status' => 'Status',
        'visibility' => 'Visibility',
        'price' => 'Price',
        'special_price' => 'SpecialPrice',
        'has_image' => '是否有图片',
        'is_bundle_child' => '是否bundle子产品',
        'bundle_parent_tpin' => 'bundle主产品TPIN',
        'bundle_parent_visible' => 'bundle主产品Approval',
        'is_parts' => '是否Parts',
        'qty_available' => '现有可售库存(所有库存)',
    ];

    public function __invoke(Request $request): StreamedResponse
    {
        $dates = $request->validate([
            'snapshot' => ['required', 'date_format:Y-m-d'],
            'since' => ['required', 'date_format:Y-m-d', 'before:snapshot'],
        ], ['since.before' => '回溯起始日必须早于快照日。']);

        $rows = DB::table('product_stock_snapshots as p')
            ->select(['p.id', ...array_keys(self::COLUMNS)])
            ->where('p.ss_date', $dates['snapshot'])
            ->whereNotExists(function (Builder $query) use ($dates): void {
                $query->selectRaw('1')->from('product_stock_snapshots as previous')
                    ->whereColumn('previous.tpin', 'p.tpin')
                    ->where('previous.ss_date', '>=', $dates['since'])
                    ->where('previous.ss_date', '<', $dates['snapshot']);
            })->lazyById(1000, 'p.id', 'id');

        return response()->streamDownload(function () use ($rows): void {
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, array_values(self::COLUMNS), escape: '');
            foreach ($rows as $row) {
                $fields = [];
                foreach (self::COLUMNS as $column => $label) {
                    $value = (string) $row->$column;
                    if (! is_numeric($value) && preg_match('/^\s*[=+@-]/', $value)) {
                        $value = "'".$value;
                    }
                    $fields[] = $value;
                }
                fputcsv($output, $fields, escape: '');
            }
            fclose($output);
        }, "stock-snapshot-{$dates['snapshot']}-since-{$dates['since']}.csv", [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
