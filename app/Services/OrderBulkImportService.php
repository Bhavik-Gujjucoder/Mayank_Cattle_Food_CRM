<?php

namespace App\Services;

use App\Models\BrandManagement;
use App\Models\DealerManagement;
use App\Models\OrderManagement;
use App\Models\Product;
use App\Models\User;
use App\Support\SalesScope;
use App\Support\SodaOrderPriceBasis;
use App\Support\SpreadsheetImport;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderBulkImportService
{
    private const MAX_ROWS = 500;

    /**
     * @return array{created: int, ids: list<string>}
     */
    public function import(UploadedFile $file): array
    {
        $rows = SpreadsheetImport::rows($file);
        if ($rows->isEmpty()) {
            $this->fail(['The file has no order rows. Put data on the first sheet under the sample headings.']);
        }
        if ($rows->count() > self::MAX_ROWS) {
            $this->fail(['The file has more than ' . self::MAX_ROWS . ' data rows.']);
        }

        $brokers = $this->indexByName(
            User::query()->brokers()->active()->get(['id', 'name'])
        );
        $brands = $this->indexByName(
            BrandManagement::query()->where('status', 1)->get(['id', 'name'])
        );
        $dealers = DealerManagement::query()->with('brands:id')->get(['id', 'broker_id', 'brand_id', 'code_no', 'firm_shop_address']);
        $dealersByCode = [];
        foreach ($dealers as $dealer) {
            $dealersByCode[mb_strtolower(trim((string) $dealer->code_no))] = $dealer;
        }
        $products = Product::query()->where('status', 1)->get(['id', 'name', 'brand_id']);

        $groups = [];
        $errors = [];

        foreach ($rows as $entry) {
            $rowNo = $entry['row'];
            $data = $entry['data'];
            $groupKey = SpreadsheetImport::text($data, 'total_product_order_id');
            if ($groupKey === '') {
                $errors[] = "Row {$rowNo}: Total Product Order ID is required.";
                continue;
            }

            $date = SpreadsheetImport::date($data['order_date'] ?? null);
            $brokerName = SpreadsheetImport::text($data, 'broker');
            $brandName = SpreadsheetImport::text($data, 'brand');
            $dealerCode = SpreadsheetImport::text($data, 'dealer_code');
            $address = SpreadsheetImport::text($data, 'delivery_address');
            $paymentStatus = mb_strtolower(SpreadsheetImport::text($data, 'payment_status'));
            $paymentType = mb_strtolower(SpreadsheetImport::text($data, 'payment_type'));
            $partialRaw = $data['partial_paid_amount'] ?? '';
            $productName = SpreadsheetImport::text($data, 'product');
            $qty = SpreadsheetImport::wholeNumber($data['qty'] ?? null);
            $price = SpreadsheetImport::number($data['unit_price'] ?? null);
            $contractRaw = $data['contract_kg'] ?? '';
            $contractKg = null;
            if ($contractRaw !== null && $contractRaw !== '') {
                $contractKg = SpreadsheetImport::number($contractRaw);
                if ($contractKg === null || $contractKg < 0) {
                    $errors[] = "Row {$rowNo}: Contract KG must be a number of 0 or more.";
                    $contractKg = null;
                } elseif ($contractKg == 0.0) {
                    $contractKg = null;
                } else {
                    $contractKg = round($contractKg, 2);
                }
            }

            if (! $date) {
                $errors[] = "Row {$rowNo}: Order date must be YYYY-MM-DD.";
            }
            if (! in_array($paymentStatus, ['unpaid', 'paid', 'partial'], true)) {
                $errors[] = "Row {$rowNo}: Payment status must be unpaid, paid, or partial.";
            }
            if (! in_array($paymentType, ['cash', 'credit'], true)) {
                $errors[] = "Row {$rowNo}: Payment type must be cash or credit.";
            }

            $partial = null;
            if ($paymentStatus === 'partial') {
                $partial = SpreadsheetImport::number($partialRaw);
                if ($partial === null || $partial < 0) {
                    $errors[] = "Row {$rowNo}: Partial paid amount is required when payment status is partial.";
                    $partial = null;
                }
            }

            if ($productName === '') {
                $errors[] = "Row {$rowNo}: Product is required.";
            }
            if ($contractKg !== null && ($data['qty'] ?? '') === '') {
                $qty = 0;
            }
            if ($qty === null || $qty < 0 || ($contractKg === null && $qty < 1)) {
                $errors[] = $contractKg === null
                    ? "Row {$rowNo}: Qty must be a whole number of at least 1."
                    : "Row {$rowNo}: Qty must be a whole number of 0 or more when Contract KG is filled.";
            }
            if ($price === null || $price < 0) {
                $errors[] = "Row {$rowNo}: Unit price must be a number of 0 or more.";
            }

            $priceBasis = null;
            if ($contractKg !== null) {
                $priceBasis = SodaOrderPriceBasis::normalize(SpreadsheetImport::text($data, 'price_basis'));
                if ($priceBasis === null) {
                    $errors[] = "Row {$rowNo}: Price Basis is required for a Contract KG row. Use For, To Pay, or Freight.";
                }
            }

            $header = implode('|', [
                $date ?? '',
                mb_strtolower($brokerName),
                mb_strtolower($brandName),
                mb_strtolower($dealerCode),
                mb_strtolower($address),
                $paymentStatus,
                $paymentType,
                $paymentStatus === 'partial' ? (string) $partial : '',
            ]);

            if (! isset($groups[$groupKey])) {
                $groups[$groupKey] = [
                    'header' => $header,
                    'date' => $date,
                    'broker' => $brokerName,
                    'brand' => $brandName,
                    'dealer_code' => $dealerCode,
                    'address' => $address,
                    'payment_status' => $paymentStatus,
                    'payment_type' => $paymentType,
                    'partial' => $partial,
                    'lines' => [],
                ];
            } elseif ($groups[$groupKey]['header'] !== $header) {
                $errors[] = "Row {$rowNo}: Total Product Order ID {$groupKey} has different order details than its first row.";
            }

            $groups[$groupKey]['lines'][] = [
                'row' => $rowNo,
                'product' => $productName,
                'qty' => $qty,
                'price' => $price,
                'contract_kg' => $contractKg,
                'price_basis' => $priceBasis,
            ];
        }

        foreach ($groups as $groupKey => $group) {
            $kgRows = 0;
            $qtyRows = 0;
            foreach ($group['lines'] as $line) {
                if ($line['contract_kg'] !== null) {
                    $kgRows++;
                } else {
                    $qtyRows++;
                }
            }
            if ($kgRows > 0 && $qtyRows > 0) {
                $errors[] = 'Total Product Order ID ' . $groupKey . ': every product line must use the same booking mode. Use Qty on every row, or Contract KG on every row.';
            }
        }

        $user = auth()->user();
        $prepared = [];

        foreach ($groups as $groupKey => $group) {
            $firstRow = $group['lines'][0]['row'] ?? 0;
            if ($user && SalesScope::isBroker($user) && $group['broker'] === '') {
                $broker = $user;
            } else {
                $broker = $this->resolveNamed($brokers, $group['broker'], 'Broker', $firstRow, $errors);
                if ($user && SalesScope::isBroker($user) && $broker && (int) $broker->id !== (int) $user->id) {
                    $errors[] = 'Total Product Order ID ' . $groupKey . ': you can only import orders for your own broker account.';
                    $broker = null;
                }
            }
            $brand = $this->resolveNamed($brands, $group['brand'], 'Brand', $firstRow, $errors);

            $dealer = null;
            $codeKey = mb_strtolower($group['dealer_code']);
            if ($codeKey === '') {
                $errors[] = 'Total Product Order ID ' . $groupKey . ': Dealer code is required.';
            } elseif (! isset($dealersByCode[$codeKey])) {
                $errors[] = 'Total Product Order ID ' . $groupKey . ': dealer code "' . $group['dealer_code'] . '" was not found.';
            } else {
                $dealer = $dealersByCode[$codeKey];
                if ($broker && $brand && ((int) $dealer->broker_id !== (int) $broker->id || ! $dealer->sellsBrand((int) $brand->id))) {
                    $errors[] = 'Total Product Order ID ' . $groupKey . ': dealer code "' . $group['dealer_code'] . '" does not belong to that broker and brand.';
                    $dealer = null;
                }
            }

            if ($user && SalesScope::isDealer($user)) {
                $own = DealerManagement::where('user_id', $user->id)->first();
                if (! $own || ! $dealer || (int) $dealer->id !== (int) $own->id) {
                    $errors[] = 'Total Product Order ID ' . $groupKey . ': you can only import orders for your own dealer code.';
                    $dealer = null;
                }
            }

            $lines = [];
            foreach ($group['lines'] as $line) {
                if ($line['product'] === '' || $line['qty'] === null || $line['price'] === null || ! $brand) {
                    continue;
                }
                if ($line['contract_kg'] === null && $line['qty'] < 1) {
                    continue;
                }
                $matches = $products->filter(function (Product $product) use ($brand, $line) {
                    return (int) $product->brand_id === (int) $brand->id
                        && mb_strtolower(trim($product->name)) === mb_strtolower($line['product']);
                })->values();

                if ($matches->count() !== 1) {
                    $errors[] = $matches->isEmpty()
                        ? "Row {$line['row']}: product \"{$line['product']}\" was not found for this brand."
                        : "Row {$line['row']}: more than one active product is named \"{$line['product']}\" for this brand.";
                    continue;
                }

                $productId = (int) $matches->first()->id;
                $lines[] = [
                    'product_id' => $productId,
                    'qty' => (int) $line['qty'],
                    'contract_qty_kg' => $line['contract_kg'],
                    'unit_price' => round((float) $line['price'], 2),
                    'price_basis' => $line['contract_kg'] !== null ? $line['price_basis'] : null,
                    'total_price' => app(\App\Services\KgContract::class)->lineAmount((int) $line['qty'], (float) $line['price'], $line['contract_kg']),
                ];
            }

            $address = $group['address'] !== ''
                ? $group['address']
                : trim((string) ($dealer?->firm_shop_address ?? ''));

            if ($address === '' && $dealer) {
                $errors[] = 'Total Product Order ID ' . $groupKey . ': Delivery address is empty and this dealer has no shop address.';
            }

            if ($broker && $brand && $dealer && $group['date'] && $address !== '' && $lines !== []) {
                $prepared[] = [
                    'date' => $group['date'],
                    'broker_id' => (int) $broker->id,
                    'brand_id' => (int) $brand->id,
                    'dealer_id' => (int) $dealer->id,
                    'address' => $address,
                    'payment_status' => $group['payment_status'],
                    'payment_type' => $group['payment_type'],
                    'partial' => $group['payment_status'] === 'partial' ? $group['partial'] : null,
                    'lines' => $lines,
                ];
            }
        }

        if ($errors !== []) {
            $this->fail($errors);
        }

        $ids = [];
        DB::transaction(function () use ($prepared, &$ids) {
            foreach ($prepared as $orderData) {
                $date = Carbon::parse($orderData['date']);
                $order = OrderManagement::create([
                    'unique_order_id' => $this->nextOrderId($date),
                    'order_type' => OrderManagement::TYPE_SODA,
                    'broker_id' => $orderData['broker_id'],
                    'brand_id' => $orderData['brand_id'],
                    'dealer_id' => $orderData['dealer_id'],
                    'order_date' => $orderData['date'],
                    'delivery_address' => $orderData['address'],
                    'payment_status' => $orderData['payment_status'],
                    'payment_type' => $orderData['payment_type'],
                    'partial_paid_amount' => $orderData['partial'],
                    'total_order_amount' => array_sum(array_column($orderData['lines'], 'total_price')),
                    'grand_total' => array_sum(array_column($orderData['lines'], 'total_price')),
                    'status' => 1,
                ]);
                $order->items()->createMany($orderData['lines']);
                $ids[] = $order->unique_order_id;
            }
        });

        return ['created' => count($ids), 'ids' => $ids];
    }

    /**
     * @return array{created: int, ids: list<string>}
     */
    public function importRetail(UploadedFile $file): array
    {
        if (! SalesScope::hasGlobalAccess()) {
            abort(403, 'Retail orders are available to admin and staff only.');
        }

        $rows = SpreadsheetImport::rows($file);
        if ($rows->isEmpty()) {
            $this->fail(['The file has no order rows. Put data on the first sheet under the sample headings.']);
        }
        if ($rows->count() > self::MAX_ROWS) {
            $this->fail(['The file has more than ' . self::MAX_ROWS . ' data rows.']);
        }

        $brands = $this->indexByName(BrandManagement::query()->where('status', 1)->get(['id', 'name']));
        $products = Product::query()->where('status', 1)->get(['id', 'name', 'brand_id']);
        $groups = [];
        $errors = [];

        foreach ($rows as $entry) {
            $rowNo = $entry['row'];
            $data = $entry['data'];
            $groupKey = SpreadsheetImport::text($data, 'total_product_order_id');
            if ($groupKey === '') {
                $errors[] = "Row {$rowNo}: Total Product Order ID is required.";
                continue;
            }

            $date = SpreadsheetImport::date($data['order_date'] ?? null);
            $party = SpreadsheetImport::text($data, 'party_name');
            $brandName = SpreadsheetImport::text($data, 'brand');
            $note = SpreadsheetImport::text($data, 'note');
            $paymentStatus = mb_strtolower(SpreadsheetImport::text($data, 'payment_status'));
            $paymentType = mb_strtolower(SpreadsheetImport::text($data, 'payment_type'));
            $productName = SpreadsheetImport::text($data, 'product');
            $qty = SpreadsheetImport::wholeNumber($data['qty'] ?? null);
            $price = SpreadsheetImport::number($data['unit_price'] ?? null);
            $partial = null;

            if (! $date) {
                $errors[] = "Row {$rowNo}: Order date must be YYYY-MM-DD.";
            }
            if ($party === '') {
                $errors[] = "Row {$rowNo}: Party name is required.";
            }
            if (! in_array($paymentStatus, ['unpaid', 'paid', 'partial'], true)) {
                $errors[] = "Row {$rowNo}: Payment status must be unpaid, paid, or partial.";
            }
            if (! in_array($paymentType, ['cash', 'credit'], true)) {
                $errors[] = "Row {$rowNo}: Payment type must be cash or credit.";
            }
            if ($paymentStatus === 'partial') {
                $partial = SpreadsheetImport::number($data['partial_paid_amount'] ?? '');
                if ($partial === null || $partial < 0) {
                    $errors[] = "Row {$rowNo}: Partial paid amount is required when payment status is partial.";
                    $partial = null;
                }
            }
            if ($productName === '') {
                $errors[] = "Row {$rowNo}: Product is required.";
            }
            if ($qty === null || $qty < 1) {
                $errors[] = "Row {$rowNo}: Qty must be a whole number of at least 1.";
            }
            if ($price === null || $price < 0) {
                $errors[] = "Row {$rowNo}: Unit price must be a number of 0 or more.";
            }

            if (! isset($groups[$groupKey])) {
                $groups[$groupKey] = compact('date', 'party', 'brandName', 'note', 'paymentStatus', 'paymentType', 'partial') + ['lines' => []];
            } elseif (count($groups[$groupKey]['lines']) >= 1) {
                $errors[] = "Row {$rowNo}: a retail order can have only one product.";
            }

            $groups[$groupKey]['lines'][] = [
                'row' => $rowNo,
                'product' => $productName,
                'qty' => $qty,
                'price' => $price,
            ];
        }

        $prepared = [];
        foreach ($groups as $groupKey => $group) {
            $brand = $this->resolveNamed($brands, $group['brandName'], 'Brand', $group['lines'][0]['row'] ?? 0, $errors);
            $line = $group['lines'][0] ?? null;
            if (! $brand || ! $line || $line['product'] === '' || $line['qty'] === null || $line['price'] === null || ! $group['date'] || $group['party'] === '') {
                continue;
            }
            if (count($group['lines']) !== 1) {
                continue;
            }
            $matches = $products->filter(function (Product $product) use ($brand, $line) {
                return (int) $product->brand_id === (int) $brand->id
                    && mb_strtolower(trim($product->name)) === mb_strtolower($line['product']);
            })->values();
            if ($matches->count() !== 1) {
                $errors[] = $matches->isEmpty()
                    ? "Row {$line['row']}: product \"{$line['product']}\" was not found for this brand."
                    : "Row {$line['row']}: more than one active product is named \"{$line['product']}\" for this brand.";
                continue;
            }
            $prepared[] = [
                'date' => $group['date'],
                'party_name' => $group['party'],
                'brand_id' => (int) $brand->id,
                'note' => $group['note'] !== '' ? $group['note'] : null,
                'payment_status' => $group['paymentStatus'],
                'payment_type' => $group['paymentType'],
                'partial' => $group['paymentStatus'] === 'partial' ? $group['partial'] : null,
                'product_id' => (int) $matches->first()->id,
                'qty' => (int) $line['qty'],
                'unit_price' => round((float) $line['price'], 2),
            ];
        }

        if ($errors !== []) {
            $this->fail($errors);
        }

        $ids = [];
        DB::transaction(function () use ($prepared, &$ids) {
            foreach ($prepared as $orderData) {
                $total = round($orderData['qty'] * $orderData['unit_price'], 2);
                $order = OrderManagement::create([
                    'unique_order_id' => $this->nextOrderId(Carbon::parse($orderData['date'])),
                    'order_type' => OrderManagement::TYPE_RETAIL,
                    'broker_id' => null,
                    'brand_id' => $orderData['brand_id'],
                    'dealer_id' => null,
                    'party_name' => $orderData['party_name'],
                    'order_date' => $orderData['date'],
                    'delivery_address' => null,
                    'note' => $orderData['note'],
                    'payment_status' => $orderData['payment_status'],
                    'payment_type' => $orderData['payment_type'],
                    'partial_paid_amount' => $orderData['partial'],
                    'total_order_amount' => $total,
                    'grand_total' => $total,
                    'status' => 1,
                ]);
                $order->items()->create([
                    'product_id' => $orderData['product_id'],
                    'qty' => $orderData['qty'],
                    'unit_price' => $orderData['unit_price'],
                    'total_price' => $total,
                ]);
                $ids[] = $order->unique_order_id;
            }
        });

        return ['created' => count($ids), 'ids' => $ids];
    }

    private function nextOrderId(Carbon $date): string
    {
        $startYear = $date->month >= 4 ? $date->year : $date->year - 1;
        $prefix = 'ORD/' . $startYear . '-' . substr((string) ($startYear + 1), -2) . '/';
        $max = 0;

        foreach (OrderManagement::withTrashed()->where('unique_order_id', 'like', $prefix . '%')->pluck('unique_order_id') as $id) {
            if (preg_match('/(\d+)$/', (string) $id, $matches)) {
                $max = max($max, (int) $matches[1]);
            }
        }

        return $prefix . str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * @param  Collection<int, User|BrandManagement>  $models
     * @return array<string, User|BrandManagement|false>
     */
    private function indexByName(Collection $models): array
    {
        $map = [];
        foreach ($models as $model) {
            $key = mb_strtolower(trim((string) $model->name));
            $map[$key] = array_key_exists($key, $map) ? false : $model;
        }

        return $map;
    }

    /**
     * @param  array<string, mixed>  $map
     * @param  list<string>  $errors
     */
    private function resolveNamed(array $map, string $name, string $label, int $rowNo, array &$errors): mixed
    {
        if ($name === '') {
            $errors[] = "Row {$rowNo}: {$label} is required.";

            return null;
        }

        $key = mb_strtolower($name);
        if (! array_key_exists($key, $map) || $map[$key] === false) {
            $errors[] = array_key_exists($key, $map)
                ? "Row {$rowNo}: more than one active {$label} is named \"{$name}\"."
                : "Row {$rowNo}: {$label} \"{$name}\" was not found.";

            return null;
        }

        return $map[$key];
    }

    /** @param  list<string>  $errors */
    private function fail(array $errors): void
    {
        $shown = array_slice(array_values(array_unique($errors)), 0, 15);
        $extra = count(array_unique($errors)) - count($shown);
        if ($extra > 0) {
            $shown[] = $extra . ' more error(s). Fix the rows above and import again.';
        }

        throw ValidationException::withMessages(['file' => $shown]);
    }
}
