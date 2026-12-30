<?php

namespace App\Jobs;

use App\Models\Subscription;
use App\Services\OpenEmrProvisioningService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProvisionOpenEmrTenantJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $subscription;
    public $tries = 3;
    public $backoff = [30, 60, 120]; // Retry backoff in seconds

    /**
     * Create a new job instance.
     */
    public function __construct(Subscription $subscription)
    {
        $this->subscription = $subscription;
    }

    /**
     * Execute the job.
     */
    public function handle(OpenEmrProvisioningService $provisioningService): void
    {
        $this->subscription->refresh();
        if ($this->subscription->provision_status === 'completed' && !empty($this->subscription->openemr_database) && !empty($this->subscription->tenant_slug)) {
            Log::info("ProvisionOpenEmrTenantJob: Subscription #{$this->subscription->id} already completed with database {$this->subscription->openemr_database}. Skipping duplicate execution.");
            return;
        }

        Log::info("Executing ProvisionOpenEmrTenantJob for Subscription #{$this->subscription->id}");
        $provisionSuccess = $provisioningService->provisionTenant($this->subscription);
        $this->subscription->refresh();

        if ($provisionSuccess && $this->subscription->provision_status === 'completed') {
            if ($this->subscription->review_status === 'approved') {
                // Approved before provisioning: send Customer Site Ready email with temporary password now
                try {
                    if (!empty($this->subscription->email)) {
                        $tempPassword = $this->subscription->initial_password_encrypted;
                        \Illuminate\Support\Facades\Mail::to($this->subscription->email)->send(
                            new \App\Mail\CustomerSiteReadyMail($this->subscription, $tempPassword)
                        );
                        $this->subscription->update(['initial_password_encrypted' => null]);
                        Log::info("Customer Site Ready email dispatched after provisioning for approved subscription #{$this->subscription->id}.");
                    }
                } catch (\Exception $mailEx) {
                    Log::error("Failed to send Customer Site Ready email after provisioning for #{$this->subscription->id}: " . $mailEx->getMessage());
                }
                return;
            }

            if (!in_array($this->subscription->review_status, ['pending_review', 'approved', 'rejected'], true)) {
                $this->subscription->update(['review_status' => 'pending_review']);
            }
        }
    }

    /**
     * Handle job failure.
     */
    public function failed(Throwable $exception): void
    {
        Log::error("ProvisionOpenEmrTenantJob Failed for Subscription #{$this->subscription->id}: {$exception->getMessage()}");
        $this->subscription->update([
            'provision_status' => 'failed',
            'provision_error' => $exception->getMessage(),
        ]);
    }
}
