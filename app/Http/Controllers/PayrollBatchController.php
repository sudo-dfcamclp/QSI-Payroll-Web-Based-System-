<?php

namespace App\Http\Controllers;

use App\Services\Payroll\PayrollBatchImportService;
use App\Services\Payroll\PayrollBatchMappingService;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class PayrollBatchController extends Controller
{
    public function __construct(
        private PayrollBatchImportService $batch,
        private PayrollBatchMappingService $mapper
    ) {}

    public function employees(Request $request)
    {
        $v = $this->check($request);

        return response()->json([
            'columns' => $this->batch->columns(),
            'data' => $this->batch->employees($v['client_id'], $v['period_id']),
        ]);
    }

    public function template(Request $request)
    {
        $v = $this->check($request, ['include_done' => ['nullable', 'boolean']]);
        $book = $this->batch->template($v['client_id'], $v['period_id'], $request->boolean('include_done'));

        return response()->streamDownload(
            fn () => (new Xlsx($book))->save('php://output'),
            "batch-payroll-{$v['client_id']}-{$v['period_id']}.xlsx"
        );
    }

    public function upload(Request $request)
    {
        $v = $this->check($request, [
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'],
            'sheet' => ['nullable', 'string'],
            'header_row' => ['nullable', 'integer', 'min:1'],
            'mapping' => ['nullable', 'json'],
        ]);
        $path = $request->file('file')->getRealPath();
        $book = $this->mapper->load($path);

        // May _meta sheet = system template.
        if ($book->getSheetByName('_meta')) {
            return response()->json(['data' => $this->batch->parse($path, $v['client_id'], $v['period_id'])]);
        }

        if (empty($v['mapping'])) {
            return response()->json(['mapping' => $this->mapper->inspect($book, $v['sheet'] ?? null, $v['header_row'] ?? null)]);
        }

        return response()->json(['data' => $this->mapper->parse(
            $book, $v['sheet'], (int) $v['header_row'], json_decode($v['mapping'], true), $v['client_id'], $v['period_id']
        )]);
    }

    public function compute(Request $request)
    {
        $v = $this->check($request, $this->rowRules(50));

        return response()->json(['data' => $this->batch->compute($v['client_id'], $v['period_id'], $request->input('rows'))]);
    }

    public function save(Request $request)
    {
        $v = $this->check($request, $this->rowRules(25));
        set_time_limit(120);

        return response()->json(['data' => $this->batch->save($v['client_id'], $v['period_id'], $request->input('rows'))]);
    }

    private function rowRules(int $max): array
    {
        return [
            'rows' => ['required', 'array', "max:{$max}"],
            'rows.*.emp_id' => ['required', 'integer'],
            'rows.*.inputs' => ['present', 'array'],
        ];
    }

    private function check(Request $request, array $extra = []): array
    {
        $v = $request->validate($extra + [
            'client_id' => ['required', 'integer'],
            'period_id' => ['required', 'integer'],
        ]);
        $v['client_id'] = (int) $v['client_id'];
        $v['period_id'] = (int) $v['period_id'];

        return $v;
    }
}