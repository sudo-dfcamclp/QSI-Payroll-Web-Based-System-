<?php

namespace App\Http\Controllers;

use App\Models\DeductionTypes;
use App\Models\EmployeeDeductions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Throwable;

class DeductionTypeController extends Controller
{
    // Fetch all deduction types
    public function index()
    {
        $types = DeductionTypes::orderBy('id', 'desc')->get();

        return response()->json([
            'success' => true,
            'data' => $types
        ]);
    }

    // Store new deduction type
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:255|unique:deduction_types,title',
            'description' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $type = DeductionTypes::create([
            'title' => $request->title,
            'description' => $request->description,
            'status' => 1,
            'entry_by' => Auth::id(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Deduction type added successfully.',
            'data' => $type
        ]);
    }

    // Placeholder for future updates
    public function update(Request $request, $id)
    {
        return response()->json(['success' => false, 'message' => 'Update not yet implemented.']);
    }

    // 🆕 Delete deduction type
    public function destroy($id)
    {
        try {
            $type = DeductionTypes::findOrFail($id);

            // Check if this deduction type is being used by any employee deduction
            $isUsed = EmployeeDeductions::where('deduction_type_id', $id)->exists();

            if ($isUsed) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete this deduction type because it is already assigned to one or more employees.'
                ], 400);
            }

            $type->delete();

            return response()->json([
                'success' => true,
                'message' => 'Deduction type deleted successfully.'
            ]);

        } catch (Throwable $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'Unable to delete deduction type.'
            ], 500);
        }
    }
}