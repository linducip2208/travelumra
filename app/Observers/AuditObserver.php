<?php

namespace App\Observers;

use App\Services\AuditTrail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AuditObserver
{
    protected array $sensitive = ['password', 'remember_token', 'token', 'api_key', 'secret'];

    public function created(Model $model): void
    {
        $this->record('created', $model, null, $this->filter($model->getAttributes()));
    }

    public function updated(Model $model): void
    {
        $changes = $this->filter($model->getChanges());
        if (empty($changes)) {
            return;
        }

        $old = [];
        foreach (array_keys($changes) as $key) {
            $old[$key] = $model->getOriginal($key);
        }

        $this->record('updated', $model, $this->filter($old), $changes);
    }

    public function deleted(Model $model): void
    {
        $this->record('deleted', $model, $this->filter($model->getOriginal()), null);
    }

    protected function record(string $action, Model $model, ?array $old, ?array $new): void
    {
        try {
            $entityType = Str::snake(class_basename($model));
            AuditTrail::log($action, $entityType, $model->getKey(), $old, $new);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Audit log failed: ' . $e->getMessage());
        }
    }

    protected function filter(array $values): array
    {
        return collect($values)
            ->reject(fn ($value, $key) => in_array(strtolower((string) $key), $this->sensitive, true))
            ->map(function ($value) {
                if ($value instanceof \BackedEnum) {
                    return $value->value;
                }
                if ($value instanceof \DateTimeInterface) {
                    return $value->format('Y-m-d H:i:s');
                }
                if (is_array($value) || is_object($value)) {
                    return json_decode(json_encode($value), true);
                }
                return $value;
            })
            ->all();
    }
}
