<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable()->unique();
            $table->enum('role', ['admin', 'staff'])->default('staff');
            $table->boolean('active')->default(true);
            $table->date('birthday')->nullable();
            foreach (['sex', 'phone', 'street', 'city', 'province', 'postal_code'] as $field) {
                $table->string($field)->nullable();
            }
        });
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->text('description')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            foreach (['contact_person', 'phone', 'email', 'address', 'delivery_schedule'] as $field) {
                $table->string($field)->nullable();
            }
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained();
            $table->string('code')->unique();
            $table->string('name')->index();
            $table->string('unit');
            $table->text('description')->nullable();
            $table->unsignedInteger('reorder_level')->default(0);
            $table->boolean('expiry_tracked');
            $table->boolean('active')->default(true);
            $table->decimal('average_cost', 16, 6)->default(0);
            $table->timestamps();
        });
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->foreignId('supplier_id')->constrained();
            $table->foreignId('actor_id')->constrained('users');
            $table->enum('status', ['draft', 'ordered', 'partial', 'received', 'cancelled'])->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('purchase_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained();
            $table->foreignId('item_id')->constrained();
            $table->unsignedInteger('ordered');
            $table->unsignedInteger('received')->default(0);
            $table->unique(['purchase_order_id', 'item_id']);
        });
        Schema::create('stock_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained();
            $table->foreignId('supplier_id')->constrained();
            $table->string('lot');
            $table->date('expiry_date')->nullable();
            $table->date('received_on');
            $table->decimal('receipt_cost', 14, 4);
            $table->unsignedInteger('remaining');
            $table->boolean('quarantined')->default(false);
            $table->index(['item_id', 'quarantined', 'expiry_date', 'received_on']);
        });
        Schema::create('inventory_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->enum('type', ['in', 'out', 'adjustment', 'reversal'])->index();
            $table->date('posted_on')->index();
            $table->foreignId('actor_id')->constrained('users');
            $table->foreignId('supplier_id')->nullable()->constrained();
            $table->foreignId('purchase_order_id')->nullable()->constrained();
            $table->foreignId('reverses_id')->nullable()->unique()->constrained('inventory_transactions');
            $table->string('requester')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('archived_at')->nullable()->index();
            $table->timestamps();
        });
        Schema::create('transaction_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventory_transaction_id')->constrained();
            $table->foreignId('item_id')->constrained();
            $table->foreignId('stock_batch_id')->constrained();
            $table->integer('quantity');
            $table->decimal('unit_cost', 16, 6);
        });
        Schema::create('permission_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requester_id')->constrained('users');
            $table->foreignId('reviewer_id')->nullable()->constrained('users');
            $table->string('request_type');
            $table->text('details');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending')->index();
            $table->text('decision_note')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users');
            $table->string('action')->index();
            $table->string('subject');
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('details')->nullable();
            $table->timestamp('created_at')->index();
        });
        Schema::create('inventory_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('near_expiry_days')->default(90);
        });
    }

    public function down(): void
    {
        foreach (['inventory_settings', 'activity_logs', 'permission_requests', 'transaction_lines',
            'inventory_transactions', 'stock_batches', 'purchase_order_lines', 'purchase_orders',
            'items', 'suppliers', 'categories'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn(['username', 'role', 'active', 'birthday', 'sex',
                'phone', 'street', 'city', 'province', 'postal_code']);
        });
    }
};
