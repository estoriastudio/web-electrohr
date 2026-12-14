<?php

namespace App\Http\Controllers;

use App\Models\Worker;
use App\Models\WorkerFile;
use App\Services\Hr\HrAudit;
use App\Services\Hr\HrFieldScope;
use App\Services\Hr\WorkerProfileService;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class WorkerFileController extends Controller
{
    private const FILE_COLUMNS = WorkerFile::DOCUMENT_COLUMNS;

    private const EXPIRATION_COLUMNS = [
        'ine_expiration_date',
        'birth_certificate_expiration_date',
        'address_proof_expiration_date',
        'nss_expiration_date',
        'license_expiration_date',
        'tax_status_expiration_date',
        'medical_certificate_expiration_date',
        'cv_expiration_date',
        'emergency_contact_ine_expiration_date',
    ];

    private const WORKER_EXPIRATION_COLUMNS = [
        'ine_expiration_date',
        'medical_certificate_expiration_date',
    ];

    public function __construct(
        private NotificationService $notification,
        private WorkerProfileService $profileService,
    ) {}

    public function show(Worker $worker): View
    {
<<<<<<< HEAD
        $this->ensureWorkerAccess($worker);
        $canManageWorkerFile = true;
=======
        $this->authorizeAccess($worker, 'hr_workers');
        $canManageWorkerFile = $this->canManageWorkers();
>>>>>>> b02b3155b425109467c5dce3d92a38c87544180e
        $workerFile = WorkerFile::firstOrCreate(['worker_id' => $worker->id]);
        $worker->load('dc3s');

        return view('human_resources.workers.file', compact('worker', 'workerFile', 'canManageWorkerFile'));
    }

    public function edit(Worker $worker): RedirectResponse
    {
        return redirect()->route('human_resources.workers.file.show', $worker);
    }

    public function update(Request $request, Worker $worker): RedirectResponse
    {
        $this->ensureWorkerAccess($worker);
        $data = $this->validatedData($request);
        $workerFile = WorkerFile::firstOrCreate(['worker_id' => $worker->id]);
        $replacedPaths = [];
        $workerExpirationData = [];

        foreach (self::WORKER_EXPIRATION_COLUMNS as $column) {
            $workerExpirationData[$column] = $data[$column] ?? null;
            unset($data[$column]);
        }

        foreach (self::FILE_COLUMNS as $column) {
            if (! $request->hasFile($column)) {
                continue;
            }

            $path = $request->file($column)->store("worker-files/{$worker->id}", 's3');

            if (! $path) {
                return redirect()->route('human_resources.workers.file.show', $worker)
                    ->with('error', 'No se pudo almacenar uno de los documentos.');
            }

            $replacedPaths[] = $workerFile->{$column};
            $data[$column] = $path;
        }

        $workerFile->update($data);
        $worker->update($workerExpirationData);

        foreach (array_filter($replacedPaths) as $path) {
            Storage::disk('s3')->delete($path);
        }

        $this->notification->send([
            'type' => 'WorkerFile',
            'action_by' => Auth::id(),
            'model_action' => 'update',
            'model_id' => $workerFile->id,
            'data' => "actualizó el expediente de {$worker->first_name} {$worker->last_name}.",
        ]);

        if ($this->profileService->clearIncompleteMarkIfComplete($worker)) {
            HrAudit::log('Expediente completo', 'Trabajador', $worker->id, $worker, 'Expediente incompleto', 'Expediente completo');
        }

        return redirect()->route('human_resources.workers.file.show', $worker)
            ->with('success', 'Expediente actualizado correctamente.');
    }

    public function download(Worker $worker, string $document): mixed
    {
<<<<<<< HEAD
        $this->ensureDownloadAccess($worker);
=======
        $this->authorizeAccess($worker, 'hr_workers');
>>>>>>> b02b3155b425109467c5dce3d92a38c87544180e
        abort_unless(in_array($document, self::FILE_COLUMNS, true), 404);

        $workerFile = $worker->file;
        $path = $workerFile?->{$document};

        abort_unless($path && Storage::disk('s3')->exists($path), 404);

        return Storage::disk('s3')->download($path);
    }

    private function validatedData(Request $request): array
    {
        $rules = ['notes' => 'nullable|string|max:1000'];

        foreach (self::FILE_COLUMNS as $column) {
            $rules[$column] = 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240';
        }

        foreach (self::EXPIRATION_COLUMNS as $column) {
            $rules[$column] = 'nullable|date';
        }

        foreach (self::WORKER_EXPIRATION_COLUMNS as $column) {
            $rules[$column] = 'nullable|date';
        }

        return $request->validate($rules);
    }

    /** RH descarga cualquier documento; el campo solo los de personas dentro de sus Obras (HR-011). */
    private function ensureDownloadAccess(Worker $worker): void
    {
<<<<<<< HEAD
        abort_unless(
            HrFieldScope::isUnrestricted() || Worker::query()->inFieldScope(Auth::user())->whereKey($worker->id)->exists(),
            403
        );
    }

    private function ensureWorkerAccess(Worker $worker): void
    {
        abort_unless(HrFieldScope::isUnrestricted(), 403);
    }
=======
        return Auth::user()->can('hr_workers.update');
    }
>>>>>>> b02b3155b425109467c5dce3d92a38c87544180e
}
