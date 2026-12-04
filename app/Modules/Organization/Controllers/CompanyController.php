<?php

namespace App\Modules\Organization\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Organization\DTOs\CreateCompanyDTO;
use App\Modules\Organization\DTOs\UpdateCompanyDTO;
use App\Modules\Organization\Requests\CreateCompanyRequest;
use App\Modules\Organization\Requests\UpdateCompanyRequest;
use App\Modules\Organization\Services\CompanyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompanyController extends Controller
{
    public function __construct(
        private readonly CompanyService $companyService
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $membership = strtolower((string) $request->query('membership', 'active'));
        $onlyTrashed = in_array($membership, ['deleted', 'trashed'], true);
        // light=1 | mode=lookup → skip branch/department counts (commercial dropdowns / pricing)
        $light = filter_var($request->query('light', false), FILTER_VALIDATE_BOOLEAN)
            || strtolower((string) $request->query('mode', '')) === 'lookup';

        $companies = $this->companyService->getAllCompanies($onlyTrashed, $light);

        return response()->json([
            'status' => 'success',
            'data'   => $companies,
        ]);
    }

    public function store(CreateCompanyRequest $request): JsonResponse
    {
        $dto = CreateCompanyDTO::fromRequest($request->validated());
        $company = $this->companyService->createCompany($dto);

        return response()->json([
            'status'  => 'success',
            'message' => 'Company created successfully.',
            'data'    => $company,
        ], 201);
    }

    public function show(string $companyId): JsonResponse
    {
        // Include soft-deleted so detail page can open deleted companies (read-only).
        $company = $this->companyService->getCompanyById($companyId, true);

        if (!$company) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Company not found or access denied.',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'data'   => $company,
        ]);
    }

    public function update(string $companyId, UpdateCompanyRequest $request): JsonResponse
    {
        $dto = UpdateCompanyDTO::fromRequest($request->validated());
        $company = $this->companyService->updateCompany($companyId, $dto);

        return response()->json([
            'status'  => 'success',
            'message' => 'Company updated successfully.',
            'data'    => $company,
        ]);
    }

    public function destroy(string $companyId): JsonResponse
    {
        $this->companyService->deleteCompany($companyId);

        return response()->json([
            'status'  => 'success',
            'message' => 'Company deleted successfully.',
        ]);
    }

    public function restore(string $companyId): JsonResponse
    {
        $company = $this->companyService->restoreCompany($companyId);

        return response()->json([
            'status'  => 'success',
            'message' => 'Company restored successfully.',
            'data'    => $company,
        ]);
    }
}
