<?php

namespace App\Console\Commands;

use App\Models\Notification;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleDocument;
use App\Services\Notification\NotificationService;
use Illuminate\Console\Command;
use Carbon\Carbon;

class SendVehicleCertificateExpiryAlerts extends Command
{
    protected $signature = 'notifications:vehicle-certificate-expiry {--date=}';
    protected $description = 'Send stored, push and email alerts for vehicle certificates nearing expiry';

    public function handle(NotificationService $notifications): int
    {
        $today = $this->option('date') ? Carbon::parse($this->option('date'))->startOfDay() : today();
        $targets = [
            $today->copy()->addMonthNoOverflow()->toDateString() => '1_month',
            $today->copy()->addDays(7)->toDateString() => '7_days',
            $today->copy()->addDays(3)->toDateString() => '3_days',
            $today->copy()->addDays(2)->toDateString() => '2_days',
            $today->copy()->addDay()->toDateString() => '1_day',
        ];
        $sent = 0;

        VehicleDocument::withoutGlobalScopes()->with('vehicle')->whereIn('expiry_date', array_keys($targets))
            ->orderBy('tenant_id')->chunkById(100, function ($documents) use ($notifications, $today, $targets, &$sent) {
                foreach ($documents as $document) {
                    $sent += $this->dispatchAlert($notifications, $today, $targets, $document->tenant_id, $document->vehicle_id,
                        $document->vehicle?->registration_number, $document->document_type, $document->expiry_date,
                        "document:{$document->id}", $document->id);
                }
            });

        // Older vehicle records may have expiry fields without a vehicle_documents row.
        $fields = ['rc' => 'rc_expiry', 'insurance' => 'insurance_expiry', 'permit' => 'permit_expiry',
            'pollution' => 'puc_expiry_date', 'fitness' => 'fitness_valid_till'];
        Vehicle::withoutGlobalScopes()->where(function ($query) use ($fields, $targets) {
            foreach ($fields as $column) $query->orWhereIn($column, array_keys($targets));
        })->chunkById(100, function ($vehicles) use ($fields, $targets, $today, $notifications, &$sent) {
            foreach ($vehicles as $vehicle) foreach ($fields as $type => $column) {
                $expiry = $vehicle->{$column};
                if (!$expiry || !isset($targets[$expiry->toDateString()])) continue;
                $hasDocument = VehicleDocument::withoutGlobalScopes()->where('vehicle_id', $vehicle->id)
                    ->where('document_type', $type)->whereDate('expiry_date', $expiry)->exists();
                if ($hasDocument) continue;
                $sent += $this->dispatchAlert($notifications, $today, $targets, $vehicle->tenant_id, $vehicle->id,
                    $vehicle->registration_number, $type, $expiry, "vehicle:{$vehicle->id}:{$type}");
            }
        });

        $this->info("Sent {$sent} certificate expiry alert(s).");
        return self::SUCCESS;
    }

    private function dispatchAlert(NotificationService $notifications, Carbon $today, array $targets, int $tenantId,
        int $vehicleId, ?string $registration, string $type, Carbon $expiry, string $sourceKey, ?int $documentId = null): int
    {
        $days = $today->diffInDays($expiry, false);
        $stage = $targets[$expiry->toDateString()];
        $eventKey = "vehicle-certificate:{$sourceKey}:{$expiry->toDateString()}:{$stage}";
        $users = User::where('tenant_id', $tenantId)->where('is_active', true)
            ->whereIn('role', ['admin', 'superadmin', 'owner', 'manager', 'operator'])->get();
        if ($users->isEmpty()) $users = User::where('tenant_id', $tenantId)->where('is_active', true)->get();
        $title = $stage === '1_month' ? 'Vehicle certificate expires in 1 month' : "Vehicle certificate expires in {$days} day" . ($days === 1 ? '' : 's');
        $message = strtoupper($type) . ' for vehicle ' . ($registration ?? '#'.$vehicleId) . ' expires on ' . $expiry->format('d M Y') . '.';
        $sent = 0;
        foreach ($users as $user) {
            if (Notification::where('user_id', $user->id)->where('event_key', $eventKey)->exists()) continue;
            $notifications->sendToUser($user, $title, $message, [
                'vehicle_id' => $vehicleId, 'vehicle_document_id' => $documentId, 'document_type' => $type,
                'expiry_date' => $expiry->toDateString(), 'days_remaining' => $days, 'reminder_stage' => $stage,
                'action' => 'vehicle_certificate_expiry',
            ], 'vehicle_certificate_expiry', $days <= 3 ? 'high' : 'medium', $eventKey);
            $sent++;
        }
        return $sent;
    }
}
