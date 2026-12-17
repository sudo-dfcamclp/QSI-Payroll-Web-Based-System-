<?php

namespace App\Http\Controllers;

use App\Models\ClientMaster;
use App\Services\Payroll\EndContractService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * End of Contract — READ-ONLY. Ang query at Excel ay nasa EndContractService.
 */
class EndContractController extends Controller
{
    public function __construct(private readonly EndContractService $service)
    {
    }

    /** GET /api/end-of-contract/options — clients + default na date range (buwan ngayon). */
    public function options(): JsonResponse
    {
        $now = Carbon::now();

        return response()->json([
            'clients' => ClientMaster::query()
                ->where('status', 'active')
                ->orderBy('client_name')
                ->get(['client_id', 'client_name']),
            'default_from' => $now->copy()->startOfMonth()->toDateString(),
            'default_to'   => $now->copy()->endOfMonth()->toDateString(),
            'status_codes' => EndContractService::EOC_CODES,
        ]);
    }

    /** GET /api/end-of-contract?date_from=&date_to=&client_id=   (o &all=1 para sa lahat ng client) */
    public function index(Request $request): JsonResponse
    {
        $f = $this->filters($request);

        // Walang napiling client at hindi "All" -> walang laman (walang error)
        if ($f['client_id'] === null && ! $f['all']) {
            return response()->json(['rows' => [], 'count' => 0]);
        }

        $today = Carbon::today();
        $rows = $this->service
            ->rows($f['client_id'], $f['from'], $f['to'], $f['include_archived'])
            ->map(fn ($e) => $this->service->toRow($e, $today))
            ->values();

        return response()->json([
            'rows'  => $rows,
            'count' => $rows->count(),
            'meta'  => [
                'date_from'    => $f['from']->toDateString(),
                'date_to'      => $f['to']->toDateString(),
                'status_codes' => EndContractService::EOC_CODES,
                'red'          => $rows->where('urgency', 'red')->count(),
                'orange'       => $rows->where('urgency', 'orange')->count(),
                'green'        => $rows->where('urgency', 'green')->count(),
                'red_days'     => EndContractService::RED_DAYS,
                'orange_days'  => EndContractService::ORANGE_DAYS,
            ],
        ]);
    }

    /** GET /api/end-of-contract/export (parehong parameters) -> .xlsx download */
    public function export(Request $request)
    {
        $f = $this->filters($request);

        if ($f['client_id'] === null && ! $f['all']) {
            return response()->json(['message' => 'Pumili ng client o piliin ang All Clients.'], 422);
        }

        try {
            $spreadsheet = $this->service->generateSpreadsheet(
                $f['client_id'], $f['from'], $f['to'], $f['include_archived']
            );
        } catch (\Exception $e) {
            // Legacy: "No Records!!!"
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->streamDownload(function () use ($spreadsheet) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save('php://output');
        }, $this->service->fileName($f['from'], $f['to']), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /** @return array{from:Carbon,to:Carbon,client_id:?int,all:bool,include_archived:bool} */
    private function filters(Request $request): array
    {
        $v = $request->validate([
            'date_from'        => ['required', 'date_format:Y-m-d'],
            'date_to'          => ['required', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'client_id'        => ['nullable', 'integer'],
            'all'              => ['nullable', 'boolean'],
            'include_archived' => ['nullable', 'boolean'],
        ]);

        $from = Carbon::createFromFormat('Y-m-d', $v['date_from'])->startOfDay();
        $to   = Carbon::createFromFormat('Y-m-d', $v['date_to'])->startOfDay();

        abort_if($from->diffInDays($to) > 3660, 422, 'Ang date range ay hindi pwedeng lumampas sa 10 taon.');

        $all = $request->boolean('all'); // All Clients = huwag pansinin ang client (legacy: @cc = 0)

        return [
            'from'             => $from,
            'to'               => $to,
            'client_id'        => ($all || empty($v['client_id'])) ? null : (int) $v['client_id'],
            'all'              => $all,
            'include_archived' => $request->boolean('include_archived'),
        ];
    }
}