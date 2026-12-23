<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\PersonalDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Requests from a person to see or erase their data. What was searched for is never logged. */
class PrivacyController extends Controller
{
    public function __construct(private readonly PersonalDataService $people, private readonly AuditLogger $audit) {}

    public function index(): Response
    {
        return Inertia::render('Privacy', ['unindexed' => $this->people->unindexed()->exists()]);
    }

    /** A POST, so the address does not end up in URLs and server logs. */
    public function search(Request $request): JsonResponse
    {
        ['email' => $email, 'phone' => $phone] = $this->person($request);
        $result = $this->people->find($email, $phone);
        $this->audit->log('person.searched', changes: ['events' => $result['events'] + $result['linked']]);

        return response()->json($result);
    }

    public function destroy(Request $request): RedirectResponse
    {
        ['email' => $email, 'phone' => $phone] = $this->person($request);
        $count = $this->people->delete($email, $phone);
        $this->audit->log('person.deleted', changes: ['events' => $count]);
        $this->toast(__('Deleted :count events of this person.', ['count' => $count]));

        return back();
    }

    /** @return array{email:?string, phone:?string} */
    private function person(Request $request): array
    {
        $data = $request->validate([
            'email' => ['nullable', 'required_without:phone', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[\d০-৯+\-\s().]{7,}$/u'],
        ]);

        return ['email' => $data['email'] ?? null, 'phone' => $data['phone'] ?? null];
    }
}
