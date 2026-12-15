<?php

namespace App\Http\Controllers;

use App\Models\BrandManagement;
use App\Models\Product;
use App\Support\ActiveDropdownValidation;
use App\Support\ProductUnit;
use Illuminate\Http\Request;
use Yajra\DataTables\DataTables;

class ProductController extends Controller
{
    /** Fixed unit options */
    private const UNITS = ProductUnit::UNITS;

    /* ------------------------------------------------------------------ */
    /*  INDEX                                                               */
    /* ------------------------------------------------------------------ */
    public function index(Request $request)
    {
        $data['page_title'] = 'Product Management';
        $data['brands']     = BrandManagement::activeForDropdown();

        if ($request->ajax()) {
            $canEdit   = auth()->user()->can('edit-product');
            $canDelete = auth()->user()->can('delete-product');

            $query = Product::with('brand');
            if ($request->has('brand_id') && $request->brand_id !== 'all' && BrandManagement::isActive((int) $request->brand_id)) {
                $query->where('brand_id', $request->brand_id);
            }

            return DataTables::of($query)
                ->addIndexColumn()
                ->addColumn('checkbox', function ($row) {
                    return '<label class="checkboxs">
                                <input type="checkbox" class="checkbox-item product_checkbox" data-id="' . $row->id . '">
                                <span class="checkmarks"></span>
                            </label>';
                })
                ->addColumn('brand_name', function ($row) {
                    return $row->brand?->name ?? '—';
                })
                // ->editColumn('price', fn($row) => '₹ ' . number_format($row->price, 2))
                ->editColumn('status', fn($row) => $row->statusBadge())
                ->addColumn('production_summary', function ($row) use ($canEdit) {
                    $on = (int) $row->include_in_production_summary === 1;
                    if (! $canEdit) {
                        return $on ? 'Yes' : 'No';
                    }

                    return '<div class="form-check form-switch mb-0" title="Count this product in the Daily Dispatch production summary">'
                        . '<input type="checkbox" class="form-check-input production-summary-toggle" data-id="' . $row->id . '"'
                        . ($on ? ' checked' : '') . '>'
                        . '</div>';
                })
                ->addColumn('payment_days_letter', function ($row) use ($canEdit) {
                    $on = (int) $row->show_first_letter_on_payment_days === 1;
                    if (! $canEdit) {
                        return $on ? 'Yes' : 'No';
                    }

                    return '<div class="form-check form-switch mb-0" title="Show this product\'s first letter under the day count on Payment Receivable">'
                        . '<input type="checkbox" class="form-check-input payment-days-letter-toggle" data-id="' . $row->id . '"'
                        . ($on ? ' checked' : '') . '>'
                        . '</div>';
                })
                ->addColumn('action', function ($row) use ($canEdit, $canDelete) {
                    $edit_btn = '<a href="javascript:void(0)" class="dropdown-item edit-btn" data-id="' . $row->id . '">
                                    <i class="ti ti-edit text-warning"></i> Edit
                                </a>';

                    $delete_btn = '<a href="javascript:void(0)" class="dropdown-item deleteProduct" data-id="' . $row->id . '">
                                    <i class="ti ti-trash text-danger"></i> Delete
                                </a>
                                <form action="' . route('product.destroy', $row->id) . '" method="POST"
                                    class="delete-form" id="delete-form-' . $row->id . '">'
                        . csrf_field() . method_field('DELETE') .
                        '</form>';

                    $action_btn  = '<div class="dropdown table-action">
                                        <a href="#" class="action-icon" data-bs-toggle="dropdown" aria-expanded="false">
                                            <i class="fa fa-ellipsis-v"></i>
                                        </a>
                                        <div class="dropdown-menu dropdown-menu-right">';
                    $action_btn .= $canEdit ? $edit_btn : '';
                    $action_btn .= $canDelete ? $delete_btn : '';
                    $action_btn .= '</div></div>';

                    return $action_btn;
                })
                ->rawColumns(['checkbox', 'status', 'production_summary', 'payment_days_letter', 'action'])
                ->make(true);
        }

        return view('product.index', $data);
    }

    /* ------------------------------------------------------------------ */
    /*  STORE                                                               */
    /* ------------------------------------------------------------------ */
    public function store(Request $request)
    {
        $request->validate([
            'name'     => 'required|string|max:255|unique:products,name,NULL,id,deleted_at,NULL',
            'brand_id' => ActiveDropdownValidation::brandId(),
            'unit'     => 'required|in:' . implode(',', self::UNITS),
            'price'    => 'nullable|numeric|min:0',
            'status'   => 'required|in:0,1',
            'include_in_production_summary' => 'nullable|in:0,1',
            'show_first_letter_on_payment_days' => 'nullable|in:0,1',
        ], [
            'name.required'     => 'Product name is required.',
            'name.unique'       => 'Product name already exists.',
            'brand_id.required' => 'Please select a brand.',
            'brand_id.exists'   => 'Selected brand is invalid.',
            'unit.required'     => 'Please select a unit.',
            'unit.in'           => 'Unit must be ' . implode(', ', self::UNITS) . '.',
            // 'price.nullable'    => 'Price is optional.',
            'price.numeric'     => 'Price must be a number.',
            'price.min'         => 'Price cannot be negative.',
            'status.required'   => 'Status is required.',
        ]);

        Product::create([
            'name'     => $request->name,
            'brand_id' => $request->brand_id,
            'unit'     => $request->unit,
            'price'    => $request->price ?? 0,
            'status'   => $request->status,
            'include_in_production_summary' => $request->exists('include_in_production_summary')
                ? ($request->boolean('include_in_production_summary') ? 1 : 0)
                : 1,
            'show_first_letter_on_payment_days' => $request->boolean('show_first_letter_on_payment_days') ? 1 : 0,
        ]);

        return response()->json(['success' => true, 'message' => 'Product created successfully.']);
    }

    /* ------------------------------------------------------------------ */
    /*  EDIT                                                                */
    /* ------------------------------------------------------------------ */
    public function edit(Product $product)
    {
        return response()->json($product);
    }

    /* ------------------------------------------------------------------ */
    /*  UPDATE                                                              */
    /* ------------------------------------------------------------------ */
    public function update(Request $request, Product $product)
    {
        $request->validate([
            'name'     => 'required|string|max:255|unique:products,name,' . $product->id . ',id,deleted_at,NULL',
            'brand_id' => ActiveDropdownValidation::brandId(),
            'unit'     => 'required|in:' . implode(',', self::UNITS),
            'price'    => 'nullable|numeric|min:0',
            'status'   => 'required|in:0,1',
            'include_in_production_summary' => 'nullable|in:0,1',
            'show_first_letter_on_payment_days' => 'nullable|in:0,1',
        ], [
            'name.required'     => 'Product name is required.',
            'name.unique'       => 'Product name already exists.',
            'brand_id.required' => 'Please select a brand.',
            'brand_id.exists'   => 'Selected brand is invalid.',
            'unit.required'     => 'Please select a unit.',
            'unit.in'           => 'Unit must be ' . implode(', ', self::UNITS) . '.',
            // 'price.required'    => 'Price is required.',
            'price.numeric'     => 'Price must be a number.',
            'price.min'         => 'Price cannot be negative.',
            'status.required'   => 'Status is required.',
        ]);

        $product->update([
            'name'     => $request->name,
            'brand_id' => $request->brand_id,
            'unit'     => $request->unit,
            'price'    => $request->price ?? 0,
            'status'   => $request->status,
            'include_in_production_summary' => $request->exists('include_in_production_summary')
                ? ($request->boolean('include_in_production_summary') ? 1 : 0)
                : 1,
            'show_first_letter_on_payment_days' => $request->boolean('show_first_letter_on_payment_days') ? 1 : 0,
        ]);

        return response()->json(['success' => true, 'message' => 'Product updated successfully.']);
    }

    public function toggleProductionSummary(Request $request, Product $product)
    {
        $request->validate([
            'include_in_production_summary' => 'required|in:0,1',
        ]);

        $product->update([
            'include_in_production_summary' => $request->boolean('include_in_production_summary') ? 1 : 0,
        ]);

        return response()->json([
            'success' => true,
            'message' => $product->include_in_production_summary
                ? 'This product is included in the production summary.'
                : 'This product is left out of the production summary.',
        ]);
    }

    public function togglePaymentDaysLetter(Request $request, Product $product)
    {
        $request->validate([
            'show_first_letter_on_payment_days' => 'required|in:0,1',
        ]);

        $product->update([
            'show_first_letter_on_payment_days' => $request->boolean('show_first_letter_on_payment_days') ? 1 : 0,
        ]);

        return response()->json([
            'success' => true,
            'message' => $product->show_first_letter_on_payment_days
                ? 'This product\'s first letter will show under payment receivable days.'
                : 'This product\'s first letter is left off payment receivable days.',
        ]);
    }

    public function destroy(Product $product)
    {
        $product->delete();
        return redirect()->route('product.index')->with('success', 'Product deleted successfully.');
    }

    /* ------------------------------------------------------------------ */
    /*  BULK DELETE                                                         */
    /* ------------------------------------------------------------------ */
    public function bulkDelete(Request $request)
    {
        $ids = $request->ids;
        if (! empty($ids)) {
            Product::whereIn('id', $ids)->delete();
            return response()->json(['message' => 'Selected products deleted successfully.']);
        }
        return response()->json(['message' => 'No records selected.'], 400);
    }
}
