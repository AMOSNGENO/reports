<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 120)->unique();
            $table->json('aliases')->nullable();
            $table->decimal('daily_target', 14, 2)->default(0);
            $table->boolean('expected_daily_submission')->default(true);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('staff', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('email', 254)->unique();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_business_unit_leader')->default(false);
            $table->boolean('expected_daily_submission')->default(true);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['branch_id', 'active']);
        });

        Schema::create('report_types', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('name', 120);
            $table->string('file_extensions', 120);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('email_submissions', function (Blueprint $table) {
            $table->id();
            $table->string('mailbox', 254);
            $table->string('folder', 160)->default('INBOX');
            $table->unsignedBigInteger('mailbox_uid')->nullable();
            $table->text('message_id')->nullable();
            $table->char('message_id_hash', 64)->nullable()->unique();
            $table->foreignId('staff_id')->nullable()->constrained()->nullOnDelete();
            $table->string('sender_email', 254)->index();
            $table->json('recipients')->nullable();
            $table->string('subject', 998)->nullable();
            $table->timestamp('message_date')->nullable()->index();
            $table->longText('body_excerpt')->nullable();
            $table->string('status', 32)->default('received')->index();
            $table->unsignedInteger('attempt_count')->default(0);
            $table->timestamp('processed_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
            $table->unique(['mailbox', 'folder', 'mailbox_uid']);
        });

        Schema::create('email_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_submission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('report_type_id')->nullable()->constrained()->nullOnDelete();
            $table->string('original_filename', 255);
            $table->string('mime_type', 160)->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->char('sha256', 64)->index();
            $table->string('storage_path', 500);
            $table->foreignId('duplicate_of_id')->nullable()->constrained('email_attachments')->nullOnDelete();
            $table->string('status', 32)->default('queued')->index();
            $table->timestamp('processed_at')->nullable();
            $table->json('parser_metadata')->nullable();
            $table->timestamps();
            $table->index(['report_type_id', 'status']);
        });

        Schema::create('daily_sales_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('staff_submitter_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->foreignId('source_attachment_id')->index()->constrained('email_attachments');
            $table->string('business_unit_leader', 160)->nullable();
            $table->date('report_date')->index();
            $table->decimal('device_sales_total', 14, 2)->nullable();
            $table->decimal('out_of_warranty_total', 14, 2)->nullable();
            $table->decimal('in_warranty_total', 14, 2)->nullable();
            $table->decimal('accessories_total', 14, 2)->nullable();
            $table->decimal('airtime_total', 14, 2)->nullable();
            $table->decimal('lines_total', 14, 2)->nullable();
            $table->decimal('simex_total', 14, 2)->nullable();
            $table->decimal('mpesa_total', 14, 2)->nullable();
            $table->decimal('grand_total_sales', 14, 2)->nullable();
            $table->decimal('deposit_utilised', 14, 2)->nullable();
            $table->decimal('paybill', 14, 2)->nullable();
            $table->decimal('bank_deposits', 14, 2)->nullable();
            $table->decimal('cash', 14, 2)->nullable();
            $table->decimal('total_banking', 14, 2)->nullable();
            $table->decimal('variance', 14, 2)->nullable();
            $table->text('notes')->nullable();
            $table->decimal('reconciliation_difference', 14, 2)->nullable();
            $table->string('validation_status', 32)->default('valid')->index();
            $table->json('raw_fields')->nullable();
            $table->timestamps();
            $table->unique(['branch_id', 'report_date']);
        });

        Schema::create('sales_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('daily_sales_report_id')->constrained()->cascadeOnDelete();
            $table->string('category', 40)->index();
            $table->string('item_name', 255)->nullable();
            $table->string('serial_number', 160)->nullable()->index();
            $table->string('job_card_number', 120)->nullable();
            $table->text('description')->nullable();
            $table->decimal('quantity', 14, 3)->nullable();
            $table->decimal('amount', 14, 2)->nullable();
            $table->json('raw_fields')->nullable();
            $table->timestamps();
        });

        Schema::create('inventory_valuation_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_attachment_id')->unique()->constrained('email_attachments');
            $table->date('report_date')->index();
            $table->timestamp('snapshot_at')->nullable();
            $table->decimal('total_inventory_value', 16, 2)->nullable();
            $table->decimal('item_value_sum', 16, 2)->nullable();
            $table->string('validation_status', 32)->default('valid')->index();
            $table->json('raw_fields')->nullable();
            $table->timestamps();
        });

        Schema::create('inventory_valuation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventory_valuation_report_id')->constrained()->cascadeOnDelete();
            $table->string('item_code', 120)->nullable()->index();
            $table->text('item_description')->nullable();
            $table->string('warehouse', 120)->nullable()->index();
            $table->string('product_group', 160)->nullable()->index();
            $table->decimal('unit_cost', 16, 4)->nullable();
            $table->decimal('quantity_on_hand', 16, 3)->nullable();
            $table->decimal('inventory_value', 16, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('sage_sales_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_attachment_id')->unique()->constrained('email_attachments');
            $table->date('date_from')->nullable();
            $table->date('date_to')->nullable();
            $table->string('project_code', 120)->nullable()->index();
            $table->decimal('total_quantity', 16, 3)->nullable();
            $table->decimal('total_sales_amount', 16, 2)->nullable();
            $table->decimal('total_cost', 16, 2)->nullable();
            $table->decimal('total_profit', 16, 2)->nullable();
            $table->decimal('profit_percent', 9, 4)->nullable();
            $table->decimal('markup_percent', 9, 4)->nullable();
            $table->decimal('reconciliation_difference', 16, 2)->nullable();
            $table->string('validation_status', 32)->default('valid')->index();
            $table->json('raw_fields')->nullable();
            $table->timestamps();
        });

        Schema::create('sage_sales_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sage_sales_report_id')->constrained()->cascadeOnDelete();
            $table->string('item_code', 120)->nullable()->index();
            $table->text('item_description')->nullable();
            $table->decimal('quantity_sold', 16, 3)->nullable();
            $table->decimal('sales_amount', 16, 2)->nullable();
            $table->decimal('cost', 16, 2)->nullable();
            $table->decimal('profit', 16, 2)->nullable();
            $table->decimal('profit_percent', 9, 4)->nullable();
            $table->decimal('markup_percent', 9, 4)->nullable();
            $table->timestamps();
        });

        Schema::create('processing_errors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_submission_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('email_attachment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('stage', 60);
            $table->string('status', 32)->default('open')->index();
            $table->string('error_class', 255)->nullable();
            $table->text('message');
            $table->unsignedInteger('attempts')->default(1);
            $table->timestamp('last_attempt_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 120)->index();
            $table->string('entity_type', 120)->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->json('before_values')->nullable();
            $table->json('after_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
            $table->index(['entity_type', 'entity_id']);
        });

        foreach (config('dsr.branches') as $code => $target) {
            $branchName = $code === 'NAK' ? 'Nakuru' : $code;
            DB::table('branches')->insertOrIgnore([
                'code' => $code, 'name' => $branchName,
                'aliases' => json_encode(array_values(array_unique([$code, $branchName, ...config('dsr.branch_aliases.'.$code, [])]))),
                'daily_target' => $target, 'expected_daily_submission' => true, 'active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        foreach ([
            ['daily_sales_return', 'Daily Sales Return', 'xlsx,xls'],
            ['inventory_valuation', 'Inventory Valuation', 'pdf'],
            ['sage_sales_analysis', 'Sage Sales Analysis', 'pdf'],
        ] as [$key, $name, $extensions]) {
            DB::table('report_types')->insertOrIgnore([
                'key' => $key, 'name' => $name, 'file_extensions' => $extensions,
                'active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('processing_errors');
        Schema::dropIfExists('sage_sales_items');
        Schema::dropIfExists('sage_sales_reports');
        Schema::dropIfExists('inventory_valuation_items');
        Schema::dropIfExists('inventory_valuation_reports');
        Schema::dropIfExists('sales_transactions');
        Schema::dropIfExists('daily_sales_reports');
        Schema::dropIfExists('email_attachments');
        Schema::dropIfExists('email_submissions');
        Schema::dropIfExists('report_types');
        Schema::dropIfExists('staff');
        Schema::dropIfExists('branches');
    }
};
