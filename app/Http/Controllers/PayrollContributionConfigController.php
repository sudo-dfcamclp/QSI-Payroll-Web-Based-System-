<?php

namespace App\Http\Controllers;

use App\Models\PayrollSssConfig;
use App\Models\PayrollPagibigConfig;
use App\Models\PayrollPhilhealthConfig;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PayrollContributionConfigController extends Controller
{
    private const TYPES = ['sss', 'pagibig', 'philhealth'];

    public function index(string $type)
    {
        $this->assertType($type);

        $rows = match ($type) {
            'sss'        => PayrollSssConfig::orderBy('effective_date')->orderBy('min_wage')->get(),
            'pagibig'    => PayrollPagibigConfig::orderBy('effective_date')->orderBy('min_wage')->get(),
            'philhealth' => PayrollPhilhealthConfig::orderBy('effective_from')->get(),
        };

        return response()->json(['data' => $rows]);
    }

    public function store(Request $request, string $type)
    {
        $this->assertType($type);
        $data = $this->validateFor($type, $request);

        $row = DB::transaction(function () use ($type, $data) {
            $data['created_by'] = Auth::id();

            return match ($type) {
                'sss'        => PayrollSssConfig::create($data),
                'pagibig'    => PayrollPagibigConfig::create($data),
                'philhealth' => PayrollPhilhealthConfig::create($data),
            };
        });

        return response()->json([
            'success' => true,
            'message' => ucfirst($type) . ' configuration saved.',
            'data'    => $row,
        ], 201);
    }

    public function update(Request $request, string $type, int $id)
    {
        $this->assertType($type);
        $model = $this->modelFor($type);
        $row   = $model->findOrFail($id);

        $data = $this->validateFor($type, $request, $id);

        DB::transaction(function () use ($row, $data) {
            $row->update($data);
        });

        return response()->json([
            'success' => true,
            'message' => ucfirst($type) . ' configuration updated.',
            'data'    => $row->fresh(),
        ]);
    }

    public function destroy(string $type, int $id)
    {
        $this->assertType($type);
        $model = $this->modelFor($type);
        $row   = $model->findOrFail($id);

        DB::transaction(function () use ($row) {
            $row->delete();
        });

        return response()->json([
            'success' => true,
            'message' => ucfirst($type) . ' configuration deleted.',
        ]);
    }

    public function compute(Request $request, string $type)
    {
        $this->assertType($type);

        $validated = $request->validate([
            'salary' => 'required|numeric|min:0',
            'as_of'  => 'nullable|date',
        ]);

        $salary = (float) $validated['salary'];
        $asOf   = isset($validated['as_of']) ? Carbon::parse($validated['as_of']) : null;

        $result = match ($type) {
            'sss'        => $this->computeSss($salary, $asOf),
            'pagibig'    => $this->computePagibig($salary, $asOf),
            'philhealth' => $this->computePhilhealth($salary, $asOf),
        };

        return response()->json($result);
    }

    private function computeSss(float $salary, ?Carbon $asOf = null): array
    {
        $asOf = $asOf ?? now();

        $bracket = PayrollSssConfig::where('is_active', true)
            ->where('min_wage', '<=', $salary)
            ->where('max_wage', '>=', $salary)
            ->where('effective_date', '<=', $asOf)
            ->where(function ($q) use ($asOf) {
                $q->whereNull('end_date')->orWhere('end_date', '>=', $asOf);
            })
            ->orderByDesc('effective_date')
            ->first();

        if (! $bracket) {
            return ['total' => 0, 'ee' => 0, 'er' => 0, 'ec' => 0, 'found' => false];
        }

        $ee = (float) $bracket->ee_share;
        $er = (float) $bracket->er_share + (float) $bracket->ec_share;
        $ec = (float) $bracket->ec_share;

        return [
            'total' => round($ee + $er, 2),
            'ee'    => $ee,
            'er'    => $er,
            'ec'    => $ec,
            'found' => true,
        ];
    }

    private function computePagibig(float $salary, ?Carbon $asOf = null): array
    {
        $asOf = $asOf ?? now();

        $cfg = PayrollPagibigConfig::where('is_active', true)
            ->where('min_wage', '<=', $salary)
            ->where('max_wage', '>=', $salary)
            ->where('effective_date', '<=', $asOf)
            ->where(function ($q) use ($asOf) {
                $q->whereNull('end_date')->orWhere('end_date', '>=', $asOf);
            })
            ->orderByDesc('effective_date')
            ->first();

        if (! $cfg) {
            return ['total' => 0, 'ee' => 0, 'er' => 0, 'found' => false];
        }

        $threshold = 5000;
        $ee = $salary > $threshold ? (float) $cfg->pagibig_max : (float) $cfg->pagibig_ee;
        $er = $salary > $threshold ? (float) $cfg->pagibig_max : (float) $cfg->pagibig_er;

        return [
            'total' => round($ee + $er, 2),
            'ee'    => $ee,
            'er'    => $er,
            'found' => true,
        ];
    }

    private function computePhilhealth(float $salary, ?Carbon $asOf = null): array
    {
        $asOf = $asOf ?? now();

        $cfg = PayrollPhilhealthConfig::where('effective_from', '<=', $asOf)
            ->where(function ($q) use ($asOf) {
                $q->whereNull('effective_to')->orWhere('effective_to', '>=', $asOf);
            })
            ->orderByDesc('effective_from')
            ->first();

        if (! $cfg) {
            return ['total' => 0, 'ee' => 0, 'er' => 0, 'found' => false];
        }

        $floor   = (float) $cfg->minimum_salary;
        $ceiling = (float) $cfg->maximum_salary;

        // 0 or negative ceiling = walang cap (use salary itself)
        $effectiveCeiling = $ceiling > 0 ? $ceiling : $salary;

        $base   = max($floor, min($effectiveCeiling, $salary));
        $rate   = (float) $cfg->premium_rate;
        $eeRate = (float) $cfg->employee_share_rate;

        $total = round($base * $rate, 2);
        $ee    = round($base * $eeRate, 2);
        $er    = round($total - $ee, 2);

        $min = (float) $cfg->minimum_contribution;
        $max = (float) $cfg->maximum_contribution;
        if ($min > 0) {
            $total = max($total, $min * 2);
            $ee    = max($ee, $min);
            $er    = max($er, $min);
        }
        if ($max > 0) {
            $total = min($total, $max * 2);
            $ee    = min($ee, $max);
            $er    = min($er, $max);
        }

        return [
            'total' => round($ee + $er, 2),
            'ee'    => $ee,
            'er'    => $er,
            'found' => true,
        ];
    }

    private function assertType(string $type): void
    {
        if (! in_array($type, self::TYPES, true)) {
            abort(404, 'Unknown contribution type.');
        }
    }

    private function modelFor(string $type): string
    {
        return match ($type) {
            'sss'        => PayrollSssConfig::class,
            'pagibig'    => PayrollPagibigConfig::class,
            'philhealth' => PayrollPhilhealthConfig::class,
        };
    }

    private function validateFor(string $type, Request $request, ?int $ignoreId = null): array
    {
        return match ($type) {
            'sss' => $request->validate([
                'min_wage'       => 'required|numeric|min:0',
                'max_wage'       => 'required|numeric|min:0',
                'ee_share'       => 'required|numeric|min:0',
                'er_share'       => 'required|numeric|min:0',
                'ec_share'       => 'nullable|numeric|min:0',
                'effective_date' => 'required|date',
                'end_date'       => 'nullable|date|after_or_equal:effective_date',
                'is_active'      => 'nullable|boolean',
            ]),
            'pagibig' => $request->validate([
                'min_wage'       => 'required|numeric|min:0',
                'max_wage'       => 'required|numeric|min:0',
                'pagibig_ee'     => 'required|numeric|min:0|max:1',  
                'pagibig_er'     => 'required|numeric|min:0|max:1',  
                'mfs'            => 'required|numeric|min:0',          
                'effective_date' => 'required|date',
                'end_date'       => 'nullable|date|after_or_equal:effective_date',
                'is_active'      => 'nullable|boolean',
            ]),
            'philhealth' => $request->validate([
                'effective_from'       => 'required|date',
                'effective_to'         => 'nullable|date|after_or_equal:effective_from',
                'deduction_frequency'  => 'nullable|string|max:50',
                'premium_rate'         => 'required|numeric|min:0|max:1',
                'minimum_salary'       => 'required|numeric|min:0',
                'maximum_salary'       => 'required|numeric|min:0',
                'minimum_contribution' => 'nullable|numeric|min:0',
                'maximum_contribution' => 'nullable|numeric|min:0',
                'employee_share_rate'  => 'required|numeric|min:0|max:1',
            ]),
        };
    }
}