<?php

use App\Rules\DomainNames;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * The executor now rejects nginx_domain values that are not plain hostnames. Clean up values saved
 * before validation existed ("https://App.com/" → "app.com") so existing deploys keep working, and
 * log any that are still invalid so an admin can fix them.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('projects')->whereNotNull('nginx_domain')->orderBy('id')->each(function ($row) {
            $clean = DomainNames::normalize($row->nginx_domain);
            if ($clean !== $row->nginx_domain) {
                DB::table('projects')->where('id', $row->id)->update(['nginx_domain' => $clean]);
            }
            if ($clean !== null && Validator::make(['d' => $clean], ['d' => [new DomainNames()]])->fails()) {
                Log::warning('Project has an invalid nginx_domain; deploys with NGINX will fail until it is fixed', [
                    'project_id' => $row->id,
                    'nginx_domain' => $clean,
                ]);
            }
        });
    }

    public function down(): void
    {
        // Normalisation is not reversible (and does not need to be).
    }
};
