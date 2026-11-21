<?php
namespace App\Observers;

use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Model;

/**
 * Observer generik untuk auto-log CRUD model penting.
 *
 * Cara pakai:
 *   Model::observe(AuditableObserver::class);
 *
 * Akan mencatat ke system_logs setiap kali model di-created/updated/deleted/restored.
 * Untuk update: hanya field yang berubah (dirty) yang masuk old/new_values.
 */
class AuditableObserver
{
    public function created(Model $model): void
    {
        ActivityLogger::logModelChange(
            $model,
            'created',
            null,
            $model->getAttributes()
        );
    }

    public function updated(Model $model): void
    {
        $changes = $model->getChanges();
        if (empty($changes)) return; // tidak ada perubahan riil

        // Buang updated_at supaya log tidak menumpuk noise
        unset($changes['updated_at']);
        if (empty($changes)) return;

        $original = [];
        foreach (array_keys($changes) as $key) {
            $original[$key] = $model->getOriginal($key);
        }

        ActivityLogger::logModelChange($model, 'updated', $original, $changes);
    }

    public function deleted(Model $model): void
    {
        ActivityLogger::logModelChange(
            $model,
            'deleted',
            $model->getAttributes(),
            null
        );
    }

    public function restored(Model $model): void
    {
        ActivityLogger::logModelChange($model, 'restored', null, $model->getAttributes());
    }
}
