<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\People\Services\PhoneNormalizer;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('customer_email')->nullable()->change();
            $table->string('city')->nullable()->change();
            $table->string('country')->nullable()->change();
            $table->text('address')->nullable()->change();
        });

        Schema::table('customers', function (Blueprint $table) {
            if (!Schema::hasColumn('customers', 'phone_normalized')) {
                $table->string('phone_normalized', 20)->nullable()->after('customer_phone');
                $table->unique('phone_normalized', 'customers_phone_normalized_unique');
            }
            if (!Schema::hasColumn('customers', 'gender')) {
                $table->string('gender', 20)->nullable()->after('customer_email');
            }
            if (!Schema::hasColumn('customers', 'birthday')) {
                $table->date('birthday')->nullable()->after('gender');
            }
            if (!Schema::hasColumn('customers', 'province_code')) {
                $table->string('province_code', 10)->nullable()->after('birthday');
                $table->index('province_code', 'customers_province_code_index');
            }
            if (!Schema::hasColumn('customers', 'ward_code')) {
                $table->string('ward_code', 10)->nullable()->after('province_code');
                $table->index('ward_code', 'customers_ward_code_index');
            }
            if (!Schema::hasColumn('customers', 'note')) {
                $table->text('note')->nullable()->after('address');
            }
            if (!Schema::hasColumn('customers', 'customer_group_id')) {
                $table->unsignedBigInteger('customer_group_id')->nullable()->after('note');
                $table->index('customer_group_id', 'customers_customer_group_id_index');
            }
        });

        // Safe idempotent backfill of phone_normalized for existing customers
        $seenPhones = [];
        $existingNormalized = DB::table('customers')
            ->whereNotNull('phone_normalized')
            ->pluck('phone_normalized')
            ->all();

        foreach ($existingNormalized as $phone) {
            $seenPhones[(string) $phone] = true;
        }

        $customers = DB::table('customers')
            ->select(['id', 'customer_phone', 'phone_normalized'])
            ->orderBy('id')
            ->get();

        foreach ($customers as $row) {
            if ($row->phone_normalized !== null) {
                continue;
            }

            if ((int) $row->id === 1) {
                $candidate = PhoneNormalizer::tryNormalize($row->customer_phone);
                if ($candidate === null || isset($seenPhones[$candidate])) {
                    continue;
                }
            }

            $normalized = PhoneNormalizer::tryNormalize($row->customer_phone);
            if ($normalized !== null && !isset($seenPhones[$normalized])) {
                DB::table('customers')
                    ->where('id', $row->id)
                    ->update(['phone_normalized' => $normalized]);
                $seenPhones[$normalized] = true;
            }
        }

        // Also make suppliers address/email optional and add 2-level province/ward columns
        if (Schema::hasTable('suppliers')) {
            Schema::table('suppliers', function (Blueprint $table) {
                $table->string('supplier_email')->nullable()->change();
                $table->string('city')->nullable()->change();
                $table->string('country')->nullable()->change();
                $table->text('address')->nullable()->change();
            });

            Schema::table('suppliers', function (Blueprint $table) {
                if (!Schema::hasColumn('suppliers', 'province_code')) {
                    $table->string('province_code', 10)->nullable()->after('supplier_email');
                    $table->index('province_code', 'suppliers_province_code_index');
                }
                if (!Schema::hasColumn('suppliers', 'ward_code')) {
                    $table->string('ward_code', 10)->nullable()->after('province_code');
                    $table->index('ward_code', 'suppliers_ward_code_index');
                }
                if (!Schema::hasColumn('suppliers', 'note')) {
                    $table->text('note')->nullable()->after('address');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('suppliers')) {
            Schema::table('suppliers', function (Blueprint $table) {
                if (Schema::hasColumn('suppliers', 'province_code')) {
                    $table->dropIndex('suppliers_province_code_index');
                }
                if (Schema::hasColumn('suppliers', 'ward_code')) {
                    $table->dropIndex('suppliers_ward_code_index');
                }

                $dropCols = array_values(array_filter(
                    ['province_code', 'ward_code', 'note'],
                    fn (string $col) => Schema::hasColumn('suppliers', $col)
                ));
                if (!empty($dropCols)) {
                    $table->dropColumn($dropCols);
                }
            });

            DB::table('suppliers')->whereNull('supplier_email')->update(['supplier_email' => '']);
            DB::table('suppliers')->whereNull('city')->update(['city' => '']);
            DB::table('suppliers')->whereNull('country')->update(['country' => '']);
            DB::table('suppliers')->whereNull('address')->update(['address' => '']);

            Schema::table('suppliers', function (Blueprint $table) {
                $table->string('supplier_email')->nullable(false)->change();
                $table->string('city')->nullable(false)->change();
                $table->string('country')->nullable(false)->change();
                $table->text('address')->nullable(false)->change();
            });
        }

        Schema::table('customers', function (Blueprint $table) {
            if (Schema::hasColumn('customers', 'phone_normalized')) {
                $table->dropUnique('customers_phone_normalized_unique');
            }
            if (Schema::hasColumn('customers', 'province_code')) {
                $table->dropIndex('customers_province_code_index');
            }
            if (Schema::hasColumn('customers', 'ward_code')) {
                $table->dropIndex('customers_ward_code_index');
            }
            if (Schema::hasColumn('customers', 'customer_group_id')) {
                $table->dropIndex('customers_customer_group_id_index');
            }

            $dropCols = array_values(array_filter(
                [
                    'phone_normalized',
                    'gender',
                    'birthday',
                    'province_code',
                    'ward_code',
                    'note',
                    'customer_group_id',
                ],
                fn (string $col) => Schema::hasColumn('customers', $col)
            ));

            if (!empty($dropCols)) {
                $table->dropColumn($dropCols);
            }
        });

        DB::table('customers')->whereNull('customer_email')->update(['customer_email' => '']);
        DB::table('customers')->whereNull('city')->update(['city' => '']);
        DB::table('customers')->whereNull('country')->update(['country' => '']);
        DB::table('customers')->whereNull('address')->update(['address' => '']);

        Schema::table('customers', function (Blueprint $table) {
            $table->string('customer_email')->nullable(false)->change();
            $table->string('city')->nullable(false)->change();
            $table->string('country')->nullable(false)->change();
            $table->text('address')->nullable(false)->change();
        });
    }
};
