<?php

namespace App\Http\Controllers;

use App\Exports\DealersExport;
use App\Http\Controllers\Concerns\ExportsExcel;
use App\Models\BrandManagement;
use App\Models\CityManagement;
use App\Models\DealerCreditLedger;
use App\Models\DealerManagement;
use App\Models\StateManagement;
use App\Models\User;
use App\Support\ActiveDropdownValidation;
use App\Support\SalesScope;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Can;
use Yajra\DataTables\DataTables;

class DealerManagementController extends Controller
{
    use ExportsExcel;

    /* ------------------------------------------------------------------ */
    /*  Shared validation rules                                           */
    /* ------------------------------------------------------------------ */
    private function rules(int $ignoreId = 0): array
    {
        return [
            'profile_picture'   => 'nullable|mimes:jpg,jpeg,png,gif|max:2048',
            'broker_id'         => ActiveDropdownValidation::brokerId(),
            'code_no'           => 'required|string|max:20|unique:dealer_management,code_no,' . $ignoreId,
            'applicant_name'    => 'nullable|string|max:255',
            'firm_shop_name'    => 'required|string|max:255',
            'firm_shop_address' => 'required|string|max:500',
            'mobile_no'         => 'nullable|digits:10|unique:users,phone_no,' . $ignoreId . ',id,deleted_at,NULL',
            'pancard'           => 'nullable|string|size:10|regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/i',
            'gstin'             => 'nullable|string|size:15',
            'aadhar_card'       => 'nullable|digits:12',

            'email'             => 'nullable|email|unique:users,email,' . $ignoreId . ',id,deleted_at,NULL',
            'password'          => 'nullable|min:6|confirmed',
            'state_id'          => 'required',
            'city_id'           => 'required',
            'postal_code'       => 'nullable|string|max:6',
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  UPDATE RULES                                                      */
    /* ------------------------------------------------------------------ */
    private function updateRules(int $dealerId, int $userId): array
    {
        return [
            'profile_picture'   => 'nullable|mimes:jpg,jpeg,png,gif|max:2048',
            'broker_id'         => ActiveDropdownValidation::brokerId(),
            'code_no'           => 'required|string|max:20|unique:dealer_management,code_no,' . $dealerId,
            'applicant_name'    => 'nullable|string|max:255',
            'firm_shop_name'    => 'required|string|max:255',
            'firm_shop_address' => 'required|string|max:500',
            'mobile_no'         => 'nullable|digits:10|unique:users,phone_no,' . $userId . ',id,deleted_at,NULL',
            'pancard'           => 'nullable|string|size:10|regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/i',
            'gstin'             => 'nullable|string|size:15',
            'aadhar_card'       => 'nullable|digits:12',

            'email'             => 'nullable|email|unique:users,email,' . $userId . ',id,deleted_at,NULL',
            'password'          => 'nullable|min:6|confirmed',
            'state_id'          => 'required',
            'city_id'           => 'required',
            'postal_code'       => 'nullable|string|max:6',
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  VALIDATION MESSAGES                                               */
    /* ------------------------------------------------------------------ */
    private function messages(): array
    {
        return [
            'broker_id.required'        => 'Please select a broker.',
            'broker_id.exists'          => 'Selected broker is invalid.',
            'brand_id.required_without' => 'Please select a brand.',
            'brand_ids.required_without' => 'Please select a brand.',
            'brand_ids.min'             => 'Please select a brand.',
            'brand_ids.*.integer'       => 'Selected brand is invalid.',
            'code_no.required'          => 'Code no is required.',
            'applicant_name.required'   => 'Dealer name is required.',
            'firm_shop_name.required'   => 'Firm / shop name is required.',
            'firm_shop_address.required' => 'Firm / shop address is required.',
            'mobile_no.required'        => 'Mobile no is required.',
            'mobile_no.digits'          => 'Mobile no must be exactly 10 digits.',
            'mobile_no.unique'          => 'Mobile no is already registered.',
            // 'pancard.required'          => 'PAN card no is required.',
            'pancard.size'              => 'PAN card must be exactly 10 characters.',
            'pancard.regex'             => 'Invalid PAN format. Expected: AAAAA9999A',
            'gstin.size'                => 'GSTIN must be exactly 15 characters.',
            'aadhar_card.digits'        => 'Aadhar card must be exactly 12 digits.',
            'profile_picture.image'     => 'Profile image must be an image file.',
            'profile_picture.mimes'     => 'Allowed formats: JPG, JPEG, PNG, GIF.',
            'profile_picture.max'       => 'Profile image must not exceed 2MB.',

            // 'email.required'            => 'Email is required.',
            'email.email'               => 'Please enter a valid email address.',
            'email.unique'              => 'This email is already registered.',
            'password.confirmed'        => 'Password and Confirm Password must match.',

            'state_id.required'         => 'State is required.',
            'state_id.exists'           => 'Selected state is invalid.',
            'city_id.required'          => 'City is required.',
            'city_id.exists'            => 'Selected city is invalid.',
            'postal_code.max'           => 'Postal code cannot exceed 6 characters.',
        ];
    }

    /** @return array<string, mixed> */
    private function brandRules(): array
    {
        $activeBrand = function (string $attribute, mixed $value, \Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }
            if (! BrandManagement::isActive((int) $value)) {
                $fail('Selected brand is invalid or inactive.');
            }
        };

        return [
            'brand_id' => ['required_without:brand_ids', 'nullable', 'integer', $activeBrand],
            'brand_ids' => ['required_without:brand_id', 'array', 'min:1'],
            'brand_ids.*' => ['integer', $activeBrand],
        ];
    }

    /** @return list<int> */
    private function resolvedBrandIds(Request $request): array
    {
        $ids = $request->input('brand_ids', []);
        $ids = is_array($ids)
            ? array_values(array_unique(array_filter(array_map('intval', $ids))))
            : [];

        if ($ids === [] && $request->filled('brand_id')) {
            $ids = [(int) $request->brand_id];
        }

        return $ids;
    }

    /* ------------------------------------------------------------------ */
    /*  INDEX                                                               */
    /* ------------------------------------------------------------------ */
    public function index(Request $request)
    {
        $data['page_title'] = 'Dealers';
        $data['brokers']    = User::activeBrokersForDropdown();
        $data['brands']     = BrandManagement::activeForDropdown();
        if ($request->ajax()) {
            $canEdit   = auth()->user()->can('edit-dealer');
            $canDelete = auth()->user()->can('delete-dealer');

            $query = DealerManagement::with(['user.roles', 'broker', 'brands', 'city'])
                ->when(
                    $request->broker_id && $request->broker_id != 'all' && User::isActiveBroker((int) $request->broker_id),
                    fn ($q) => $q->where('broker_id', $request->broker_id)
                )
                ->when(
                    $request->brand_id && $request->brand_id != 'all' && BrandManagement::isActive((int) $request->brand_id),
                    fn ($q) => $q->forBrand((int) $request->brand_id)
                )
                ->when($request->start_date, fn($q) => $q->whereDate('created_at', '>=', Carbon::parse($request->start_date)->format('Y-m-d')))
                ->when($request->end_date,   fn($q) => $q->whereDate('created_at', '<=', Carbon::parse($request->end_date)->format('Y-m-d')));
            return DataTables::of($query)
                ->addIndexColumn()
                ->addColumn('checkbox', function ($row) {
                    return '<label class="checkboxs">
                            <input type="checkbox" class="dealer_checkbox" data-id="' . $row->id . '">
                            <span class="checkmarks"></span>
                        </label>';
                })
                ->addColumn('action', function ($row) use ($canEdit, $canDelete) {
                    $edit_btn = '<a href="' . route('dealer.edit', $row->id) . '"class="dropdown-item"><i class="ti ti-edit text-warning"></i> Edit</a>';
                    $delete_btn = '<a href="javascript:void(0)"class="dropdown-item delete-dealer-btn"data-id="' . $row->id . '"><i class="ti ti-trash text-danger"></i> Delete</a><form action="' . route('dealer.destroy', $row->id) . '" method="POST" class="delete-form" id="delete-dealer-form-' . $row->id . '" style="display:none;">' . csrf_field() . '' . method_field('DELETE') . '</form>';

                    $action_btn = '<div class="dropdown table-action"><a href="#" class="action-icon" data-bs-toggle="dropdown"><i class="fa fa-ellipsis-v"></i></a><div class="dropdown-menu dropdown-menu-right">';

                    $action_btn .= '<a href="' . route('dealer.credit-ledger', $row->id) . '" class="dropdown-item"><i class="ti ti-notebook text-primary"></i> Credit ledger</a>';
                    $action_btn .= $canEdit ? $edit_btn : '';
                    $action_btn .= $canDelete ? $delete_btn : '';

                    $action_btn .= '</div></div>';
                    return $action_btn;
                })
                ->addColumn('applicant_name', function ($row) {
                    $user = $row->user;
                    $profilePic = (!empty($user) && !empty($user->profile_picture))
                        ? asset('storage/profile_pictures/' . $user->profile_picture)
                        : asset('images/default-user.png');
                    $name = $user->name ?? '-';
                    $role = $user?->roles?->first()?->name ?? '';
                    return '
                        <div class="d-flex align-items-center">
                            <a href="' . $profilePic . '" target="_blank" class="avatar avatar-sm border rounded p-1 me-2">
                                <img src="' . $profilePic . '" alt="User Image">
                            </a>
                            <div>
                                <div>' . $name . '</div>
                                <small class="text-muted">' . $role . '</small>
                            </div>
                        </div>
                    ';
                })
                ->addColumn('mobile_no', function ($row) {
                    return $row->user?->phone_no ?? '-';
                })
                ->addColumn('firm_shop_name_export', function ($row) {
                    return $row->firm_shop_name;
                })
                ->addColumn('applicant_name_export', function ($row) {
                    return $row->user?->name ?? '-';
                })
                ->editColumn('firm_shop_name', function ($row) {
                    return '<a href="' . route('dealer.show', $row->id) . '" class="open-popup-model" data-id="' . $row->id . '">
                                <i class="ti ti-eye"></i> ' . e($row->firm_shop_name) . '
                            </a>';
                })
                ->editColumn('broker_id', fn($row) => $row->broker?->name ?? '-')
                ->editColumn('brand_id',  fn($row) => e($row->brandLabel()))
                ->editColumn('city_id', fn($row) => $row->city?->city_name ?? '-')
                ->editColumn('created_at', fn($row) => $row->created_at?->format('d M Y') ?? '-')
                ->filterColumn('applicant_name', function ($query, $keyword) {
                    $query->whereHas('user', function ($q) use ($keyword) {
                        $q->where('name', 'like', "%{$keyword}%");
                    });
                })
                ->filterColumn('city_id', function ($query, $keyword) {
                    $query->whereHas('city', function ($q) use ($keyword) {
                        $q->where('city_name', 'like', "%{$keyword}%");
                    });
                })
                ->filterColumn('mobile_no', function ($query, $keyword) {
                    $query->whereHas('user', function ($q) use ($keyword) {
                        $q->where('phone_no', 'like', "%{$keyword}%");
                    });
                })
                ->orderColumn('applicant_name', function ($query, $order) {
                    $query->orderBy(
                        User::select('name')->whereColumn('users.id', 'dealer_management.user_id')->limit(1),
                        strtolower((string) $order) === 'asc' ? 'asc' : 'desc'
                    );
                })
                ->orderColumn('broker_id', function ($query, $order) {
                    $query->orderBy(
                        User::select('name')->whereColumn('users.id', 'dealer_management.broker_id')->limit(1),
                        strtolower((string) $order) === 'asc' ? 'asc' : 'desc'
                    );
                })
                ->orderColumn('city_id', function ($query, $order) {
                    $query->orderBy(
                        CityManagement::select('city_name')->whereColumn('city_management.id', 'dealer_management.city_id')->limit(1),
                        strtolower((string) $order) === 'asc' ? 'asc' : 'desc'
                    );
                })
                ->orderColumn('brand_id', function ($query, $order) {
                    $direction = strtolower((string) $order) === 'asc' ? 'asc' : 'desc';
                    $query->orderByRaw(
                        "COALESCE(
                            (SELECT GROUP_CONCAT(bm.name ORDER BY bm.name SEPARATOR ', ')
                             FROM dealer_brand db
                             INNER JOIN brand_management bm ON bm.id = db.brand_id
                             WHERE db.dealer_id = dealer_management.id),
                            (SELECT bm2.name FROM brand_management bm2 WHERE bm2.id = dealer_management.brand_id LIMIT 1),
                            ''
                        ) {$direction}"
                    );
                })
                ->orderColumn('mobile_no', function ($query, $order) {
                    $query->orderBy(
                        User::select('phone_no')->whereColumn('users.id', 'dealer_management.user_id')->limit(1),
                        strtolower((string) $order) === 'asc' ? 'asc' : 'desc'
                    );
                })
                ->rawColumns(['applicant_name', 'firm_shop_name', 'action', 'checkbox'])
                ->make(true);
        }
        return view('dealer.index', $data);
    }


    /* ------------------------------------------------------------------ */
    /*  QUICK CREATE FORM (modal from Soda/Order)                         */
    /* ------------------------------------------------------------------ */
    public function quickCreateForm(Request $request)
    {
        $hasLockedPair = $request->filled('broker_id') && $request->filled('brand_id');

        $lockedBrokerId = null;
        $lockedBrandId = null;
        $broker = null;
        $brand = null;

        if ($hasLockedPair) {
            $request->validate([
                'broker_id' => ActiveDropdownValidation::brokerId(),
                'brand_id'  => ActiveDropdownValidation::brandId(),
            ]);

            $lockedBrokerId = (int) $request->broker_id;
            $lockedBrandId = (int) $request->brand_id;

            if (SalesScope::isBroker() && auth()->id() !== $lockedBrokerId) {
                abort(403, 'You can only add dealers for your own broker account.');
            }

            $broker = User::query()
                ->brokers()
                ->active()
                ->findOrFail($lockedBrokerId);

            $brand = BrandManagement::query()
                ->where('status', 1)
                ->findOrFail($lockedBrandId);

            if (SalesScope::isBroker()) {
                $allowedBrandIds = SalesScope::filterableBrands()->pluck('id');
                if (! $allowedBrandIds->contains($lockedBrandId)) {
                    abort(403, 'Selected brand is not assigned to your account.');
                }
            }
        } elseif (SalesScope::isBroker()) {
            $lockedBrokerId = auth()->id();
            $broker = User::query()
                ->brokers()
                ->active()
                ->findOrFail($lockedBrokerId);
        }

        $nextId  = (DealerManagement::max('id') ?? 0) + 1;
        $codeNo  = 'MCF' . str_pad($nextId, 6, '0', STR_PAD_LEFT);

        $brands = SalesScope::isBroker()
            ? SalesScope::filterableBrands()
            : BrandManagement::activeForDropdown();

        return view('dealer.partials.quick-create-form', [
            'lockedBrokerId' => $lockedBrokerId,
            'lockedBrandId'  => $lockedBrandId,
            'broker'         => $broker,
            'brand'          => $brand,
            'brokers'        => $lockedBrokerId ? collect() : User::activeBrokersForDropdown(),
            'brands'         => $brands,
            'code_no'        => $codeNo,
            'states'         => StateManagement::where('status', 1)->get(),
        ]);
    }

    /* ------------------------------------------------------------------ */
    /*  CREATE                                                            */
    /* ------------------------------------------------------------------ */
    public function create()
    {
        $data['page_title'] = 'Add Dealer';
        $data['brokers']    = User::activeBrokersForDropdown();
        $data['brands']     = BrandManagement::activeForDropdown();
        $data['states']     = StateManagement::where('status', 1)->get()->all();
        $nextId             = (DealerManagement::max('id') ?? 0) + 1;
        $data['code_no']    = 'MCF' . str_pad($nextId, 6, '0', STR_PAD_LEFT);

        return view('dealer.create', $data);
    }

    /* ------------------------------------------------------------------ */
    /*  STORE                                                               */
    /* ------------------------------------------------------------------ */
    public function store(Request $request)
    {
        $request->validate(array_merge($this->rules(), $this->brandRules()), $this->messages());

        if (SalesScope::isBroker() && auth()->id() !== (int) $request->broker_id) {
            abort(403, 'You can only add dealers for your own broker account.');
        }

        $profileImage = null;
        if ($request->hasFile('profile_picture')) {
            $profileImage = basename(
                $request->file('profile_picture')->store('profile_pictures', 'public')
            );
        }

        $user = User::create([
            'profile_picture' => $profileImage,
            'name'     => $request->applicant_name ?: '',
            'email'    => $request->email ?: null,
            'phone_no' => $request->mobile_no ?: null,
            'password' => Hash::make($request->filled('password') ? $request->password : Str::random(32)),
            'status'   => 1,
        ]);
        $user->assignRole('dealer');

        $brandIds = $this->resolvedBrandIds($request);

        $dealer = DealerManagement::create([
            'user_id'           => $user->id,
            'broker_id'         => $request->broker_id,
            'brand_id'          => $brandIds[0],
            'code_no'           => $request->code_no,
            'firm_shop_name'    => $request->firm_shop_name,
            'firm_shop_address' => $request->firm_shop_address,
            'pancard'           => $request->pancard ? strtoupper($request->pancard) : null,
            'gstin'             => $request->gstin ? strtoupper($request->gstin) : null,
            'aadhar_card'       => $request->aadhar_card ?: null,
            'state_id'          => $request->state_id ?: null,
            'city_id'           => $request->city_id ?: null,
            'postal_code'       => $request->postal_code ?: null,
        ]);
        $dealer->syncBrands($brandIds);

        if ($request->expectsJson()) {
            $dealer->load('user');

            return response()->json([
                'success' => true,
                'message' => 'Dealer created successfully.',
                'dealer'  => [
                    'id'                => $dealer->id,
                    'name'              => $dealer->user?->name ?? $dealer->firm_shop_name,
                    'firm_shop_name'    => $dealer->firm_shop_name,
                    'firm_shop_address' => $dealer->firm_shop_address,
                ],
            ]);
        }

        return redirect()->route('dealer.index')->with('success', 'Dealer created successfully.');
    }

    /* ------------------------------------------------------------------ */
    /*  SHOW                                                              */
    /* ------------------------------------------------------------------ */
    public function show(DealerManagement $dealer)
    {
        $data['page_title'] = 'Dealer Details';
        $data['dealer']     = $dealer->load(['user', 'brands', 'brand']);
        $html = view('dealer.show', $data)->render();

        return response()->json([
            'html' => $html,
        ]);
    }

    /* ------------------------------------------------------------------ */
    /*  EDIT                                                                */
    /* ------------------------------------------------------------------ */
    public function edit(DealerManagement $dealer)
    {
        $data['page_title'] = 'Edit Dealer';
        $data['dealer']     = $dealer->load(['user', 'brands']);
        $data['brokers']    = User::activeBrokersForDropdown();
        $data['brands']     = BrandManagement::activeForDropdown();
        $data['states']     = StateManagement::where('status', 1)->get()->all();
        $data['cities']     = CityManagement::where('state_id', $dealer->state_id)->where('status', 1)->get();

        return view('dealer.edit', $data);
    }

    /* ------------------------------------------------------------------ */
    /*  UPDATE                                                              */
    /* ------------------------------------------------------------------ */
    public function update(Request $request, DealerManagement $dealer)
    {
        $dealer->load('user');
        $request->validate(array_merge($this->updateRules($dealer->id, $dealer->user_id), $this->brandRules()), $this->messages());

        if ($request->hasFile('profile_picture')) {
            if ($dealer->user->profile_picture) {
                Storage::disk('public')->delete('profile_pictures/' . $dealer->user->profile_picture);
            }
            $profileImage = basename(
                $request->file('profile_picture')->store('profile_pictures', 'public')
            );
        } else {
            $profileImage = $dealer->user->profile_picture;
        }

        $user = [
            'profile_picture' => $profileImage,
            'name'            => $request->applicant_name ?: '',
            'email'           => $request->email ?: null,
            'phone_no'        => $request->mobile_no ?: null,
        ];
        if ($request->filled('password')) {
            $user['password'] = Hash::make($request->password);
        }
        $dealer->user->update($user);

        $brandIds = $this->resolvedBrandIds($request);

        $dealer->update([
            'broker_id'         => $request->broker_id,
            'brand_id'          => $brandIds[0],
            'code_no'           => $request->code_no,
            'firm_shop_name'    => $request->firm_shop_name,
            'firm_shop_address' => $request->firm_shop_address,
            'pancard'           => strtoupper($request->pancard),
            'gstin'             => $request->gstin ? strtoupper($request->gstin) : null,
            'aadhar_card'       => $request->aadhar_card ?: null,
            'state_id'          => $request->state_id ?: null,
            'city_id'           => $request->city_id ?: null,
            'postal_code'       => $request->postal_code ?: null,
        ]);
        $dealer->syncBrands($brandIds);

        return redirect()->route('dealer.index')->with('success', 'Dealer updated successfully.');
    }

    /* ------------------------------------------------------------------ */
    /*  DESTROY                                                             */
    /* ------------------------------------------------------------------ */
    public function destroy(DealerManagement $dealer)
    {
        $dealer->load('user');

        if ($dealer->user) {
            if ($dealer->user->profile_picture) {
                Storage::disk('public')->delete('profile_pictures/' . $dealer->user->profile_picture);
            }
            $dealer->user->delete();
        }

        $dealer->delete();
        return redirect()->route('dealer.index')->with('success', 'Dealer deleted successfully.');
    }

    /* ------------------------------------------------------------------ */
    /*  BULK DESTROY                                                        */
    /* ------------------------------------------------------------------ */
    public function bulkDelete(Request $request)
    {
        $ids = array_values(array_filter(
            (array) $request->input('ids', []),
            fn ($id) => is_numeric($id)
        ));

        if ($ids === []) {
            return response()->json(['message' => 'No records selected.'], 400);
        }

        $dealers = DealerManagement::with('user')->whereIn('id', $ids)->get();

        DB::transaction(function () use ($dealers) {
            foreach ($dealers as $dealer) {
                if ($dealer->user) {
                    if ($dealer->user->profile_picture) {
                        Storage::disk('public')->delete('profile_pictures/' . $dealer->user->profile_picture);
                    }
                    $dealer->user->delete();
                }
                $dealer->delete();
            }
        });

        return response()->json(['message' => 'Selected dealers deleted successfully.']);
    }

    /* ------------------------------------------------------------------ */
    /*  GET CITIES BY STATE                                                 */
    /* ------------------------------------------------------------------ */
    public function getCitiesByState(Request $request)
    {
        $cities = CityManagement::where('state_id', $request->state_id)->where('status', 1)->get();
        return response()->json($cities);
    }

    /* ------------------------------------------------------------------ */
    /*  GET DEALERS BY BROKER + BRAND  (used by Order create form)         */
    /* ------------------------------------------------------------------ */
    public function getDealersByBrokerBrand(Request $request)
    {
        $brokerId = (int) $request->broker_id;
        $brandId  = (int) $request->brand_id;

        if (! $brokerId || ! $brandId
            || ! User::isActiveBroker($brokerId)
            || ! BrandManagement::isActive($brandId)) {
            return response()->json([]);
        }

        $dealers = DealerManagement::with(['user', 'city'])
            ->where('broker_id', $brokerId)
            ->forBrand($brandId)
            ->get()
            ->map(fn($d) => [
                'id'                => $d->id,
                'name'              => $d->user?->name ?? $d->firm_shop_name,
                'firm_shop_name'    => $d->firm_shop_name,
                'firm_shop_address' => $d->firm_shop_address,
                'city_name'         => $d->city?->city_name,
            ]);

        return response()->json($dealers);
    }

    public function creditLedger(DealerManagement $dealer, \App\Services\DealerCreditService $credits)
    {
        $dealer->load('user:id,name');
        $entries = DealerCreditLedger::query()
            ->with([
                'fromOrder:id,unique_order_id',
                'fromTrip:id',
                'toOrder:id,unique_order_id',
                'toTrip:id',
                'creditNote:id,bags,amount,apply_as',
            ])
            ->where('dealer_id', $dealer->id)
            ->latest('id')
            ->get();

        return view('dealer.credit-ledger', [
            'page_title' => 'Credit ledger',
            'dealer' => $dealer,
            'entries' => $entries,
            'free' => $credits->freeBalance((int) $dealer->id),
        ]);
    }

    public function creditBalance(DealerManagement $dealer, \App\Services\DealerCreditService $credits)
    {
        return response()->json([
            'free' => $credits->freeBalance((int) $dealer->id),
        ]);
    }

    /* ------------------------------------------------------------------ */
    /*  EXPORT                                                            */
    /* ------------------------------------------------------------------ */
    public function export(Request $request)
    {
        $query = DealerManagement::with(['user', 'broker', 'brands', 'city', 'state'])
            ->when(
                $request->broker_id && $request->broker_id != 'all' && User::isActiveBroker((int) $request->broker_id),
                fn ($q) => $q->where('broker_id', $request->broker_id)
            )
            ->when(
                $request->brand_id && $request->brand_id != 'all' && BrandManagement::isActive((int) $request->brand_id),
                fn ($q) => $q->forBrand((int) $request->brand_id)
            )
            ->when($request->start_date, fn ($q) => $q->whereDate('created_at', '>=', Carbon::parse($request->start_date)->format('Y-m-d')))
            ->when($request->end_date, fn ($q) => $q->whereDate('created_at', '<=', Carbon::parse($request->end_date)->format('Y-m-d')))
            ->orderByDesc('id');

        return $this->downloadExcel($request, $query, DealersExport::class, 'dealers');
    }
}
