<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('employee_contracts', 'compensation_basis')) {
            Schema::table('employee_contracts', function (Blueprint $table): void {
                $table->string('compensation_basis', 16)->nullable()->after('contract_type');
            });
        }
        if (! $this->hasIndex('employee_contracts', 'employee_contracts_compensation_basis_index')) {
            Schema::table('employee_contracts', function (Blueprint $table): void {
                $table->index('compensation_basis');
            });
        }

        Schema::table('employee_contracts', function (Blueprint $table): void {
            $table->decimal('base_salary', 12, 2)->nullable()->change();
            $table->decimal('hourly_rate', 12, 2)->nullable()->change();
        });

        if (! Schema::hasColumn('employee_timesheets', 'approval_status')) {
            Schema::table('employee_timesheets', function (Blueprint $table): void {
                $table->string('approval_status', 16)->default('pending')->after('number_of_hours');
            });
        }
        if (! $this->hasIndex('employee_timesheets', 'employee_timesheets_approval_status_index')) {
            Schema::table('employee_timesheets', function (Blueprint $table): void {
                $table->index('approval_status');
            });
        }

        if (! Schema::hasColumn('employee_timesheets', 'reviewed_by')) {
            Schema::table('employee_timesheets', function (Blueprint $table): void {
                $table->foreignId('reviewed_by')->nullable()->after('approval_status');
            });
        }
        if (! $this->hasForeignKey('employee_timesheets', 'employee_timesheets_reviewed_by_foreign')) {
            Schema::table('employee_timesheets', function (Blueprint $table): void {
                $table->foreign('reviewed_by', 'employee_timesheets_reviewed_by_foreign')
                    ->references('id')
                    ->on('users')
                    ->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('employee_timesheets', 'reviewed_at')) {
            Schema::table('employee_timesheets', function (Blueprint $table): void {
                $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            });
        }
        if (! Schema::hasColumn('employee_timesheets', 'review_note')) {
            Schema::table('employee_timesheets', function (Blueprint $table): void {
                $table->string('review_note', 1000)->nullable()->after('reviewed_at');
            });
        }
        if (! Schema::hasColumn('employee_timesheets', 'source_type')) {
            Schema::table('employee_timesheets', function (Blueprint $table): void {
                $table->string('source_type')->nullable()->after('review_note');
            });
        }
        if (! Schema::hasColumn('employee_timesheets', 'source_id')) {
            Schema::table('employee_timesheets', function (Blueprint $table): void {
                $table->unsignedBigInteger('source_id')->nullable()->after('source_type');
            });
        }

        Schema::table('employee_timesheets', function (Blueprint $table): void {
            $table->decimal('number_of_hours', 8, 2)->default(0)->change();
            $table->foreignId('session_id')->nullable()->change();
        });

        // Some installations reached the unified-session schema without the
        // legacy free-form reference column. Add it when absent instead of
        // assuming the earlier session migration created it everywhere.
        if (Schema::hasColumn('employee_timesheets', 'legacy_session_reference')) {
            Schema::table('employee_timesheets', function (Blueprint $table): void {
                $table->string('legacy_session_reference')->nullable()->change();
            });
        } else {
            Schema::table('employee_timesheets', function (Blueprint $table): void {
                $table->string('legacy_session_reference')->nullable()->after('session_id');
            });
        }

        if (! $this->hasIndex('employee_timesheets', 'employee_timesheets_source_unique')) {
            Schema::table('employee_timesheets', function (Blueprint $table): void {
                $table->unique(['source_type', 'source_id'], 'employee_timesheets_source_unique');
            });
        }

        if (! Schema::hasColumn('employee_pay_slips', 'active_calculation_version')) {
            Schema::table('employee_pay_slips', function (Blueprint $table): void {
                $table->unsignedInteger('active_calculation_version')->default(0)->after('manual_amount');
            });
        }

        // Keep a dedicated child-column index before dropping the old composite
        // unique index, which may be the only index beginning with payslip ID.
        if (! $this->hasIndex('employee_pay_slip_items', 'employee_pay_slip_items_payslip_idx')) {
            Schema::table('employee_pay_slip_items', function (Blueprint $table): void {
                $table->index('employee_pay_slip_id', 'employee_pay_slip_items_payslip_idx');
            });
        }

        if ($this->hasIndex('employee_pay_slip_items', 'employee_pay_slip_items_source_unique')) {
            Schema::table('employee_pay_slip_items', function (Blueprint $table): void {
                $table->dropUnique('employee_pay_slip_items_source_unique');
            });
        }

        if (! Schema::hasColumn('employee_pay_slip_items', 'calculation_version')) {
            Schema::table('employee_pay_slip_items', function (Blueprint $table): void {
                $table->unsignedInteger('calculation_version')->default(0)->after('employee_pay_slip_id');
            });
        }
        if (! $this->hasIndex('employee_pay_slip_items', 'employee_pay_slip_items_calculation_version_index')) {
            Schema::table('employee_pay_slip_items', function (Blueprint $table): void {
                $table->index('calculation_version');
            });
        }
    }

    public function down(): void
    {
        if (DB::table('employee_contracts')->whereNotNull('compensation_basis')->exists()) {
            throw new RuntimeException('Explicit contract compensation bases are payroll source data and cannot be discarded automatically.');
        }
        if (DB::table('employee_contracts')->whereNull('base_salary')->orWhereNull('hourly_rate')->exists()) {
            throw new RuntimeException('Contract rate columns contain null values and cannot be made required again automatically.');
        }
        if (DB::table('employee_timesheets')->whereNotNull('source_type')->orWhereNotNull('source_id')->orWhereNotNull('reviewed_by')->orWhere('approval_status', '!=', 'pending')->orWhereNull('session_id')->exists()) {
            throw new RuntimeException('Timesheet source links, approvals, or nullable session references must be retained and cannot be rolled back automatically.');
        }
        if (DB::table('employee_pay_slips')->where('active_calculation_version', '>', 0)->exists()) {
            throw new RuntimeException('Gross calculation versions are payroll audit data and cannot be rolled back automatically.');
        }

        if (Schema::hasTable('employee_pay_slip_items')) {
            if (DB::table('employee_pay_slip_items')->where('calculation_version', '>', 0)->exists()) {
                throw new RuntimeException('Gross payroll calculation versions contain auditable financial history and cannot be rolled back automatically.');
            }

            if (Schema::hasColumn('employee_pay_slip_items', 'calculation_version')) {
                Schema::table('employee_pay_slip_items', function (Blueprint $table): void {
                    $table->dropColumn('calculation_version');
                });
            }
            if (! $this->hasIndex('employee_pay_slip_items', 'employee_pay_slip_items_source_unique')) {
                Schema::table('employee_pay_slip_items', function (Blueprint $table): void {
                    $table->unique(['employee_pay_slip_id', 'source_type', 'source_id'], 'employee_pay_slip_items_source_unique');
                });
            }
            if ($this->hasIndex('employee_pay_slip_items', 'employee_pay_slip_items_payslip_idx')) {
                Schema::table('employee_pay_slip_items', function (Blueprint $table): void {
                    $table->dropIndex('employee_pay_slip_items_payslip_idx');
                });
            }
        }

        if (Schema::hasColumn('employee_pay_slips', 'active_calculation_version')) {
            Schema::table('employee_pay_slips', function (Blueprint $table): void {
                $table->dropColumn('active_calculation_version');
            });
        }

        if (Schema::hasTable('employee_timesheets')) {
            if ($this->hasIndex('employee_timesheets', 'employee_timesheets_source_unique')) {
                Schema::table('employee_timesheets', function (Blueprint $table): void {
                    $table->dropUnique('employee_timesheets_source_unique');
                });
            }
            if ($this->hasForeignKey('employee_timesheets', 'employee_timesheets_reviewed_by_foreign')) {
                Schema::table('employee_timesheets', function (Blueprint $table): void {
                    $table->dropForeign('employee_timesheets_reviewed_by_foreign');
                });
            }
            $columnsToDrop = array_values(array_filter(
                ['reviewed_by', 'approval_status', 'reviewed_at', 'review_note', 'source_type', 'source_id'],
                fn (string $column): bool => Schema::hasColumn('employee_timesheets', $column),
            ));
            if ($columnsToDrop !== []) {
                Schema::table('employee_timesheets', function (Blueprint $table) use ($columnsToDrop): void {
                    $table->dropColumn($columnsToDrop);
                });
            }
            if (Schema::hasColumn('employee_timesheets', 'session_id')) {
                Schema::table('employee_timesheets', function (Blueprint $table): void {
                    $table->foreignId('session_id')->nullable(false)->change();
                });
            }
            if (Schema::hasColumn('employee_timesheets', 'legacy_session_reference')
                && DB::table('employee_timesheets')->whereNull('legacy_session_reference')->doesntExist()) {
                Schema::table('employee_timesheets', function (Blueprint $table): void {
                    $table->string('legacy_session_reference')->nullable(false)->change();
                });
            }
        }

        if (Schema::hasColumn('employee_contracts', 'compensation_basis')) {
            Schema::table('employee_contracts', function (Blueprint $table): void {
                $table->dropColumn('compensation_basis');
            });
        }
        Schema::table('employee_contracts', function (Blueprint $table): void {
            $table->decimal('base_salary', 12, 2)->nullable(false)->change();
            $table->decimal('hourly_rate', 12, 2)->nullable(false)->change();
        });
    }

    private function hasIndex(string $table, string $name): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (($index['name'] ?? null) === $name) {
                return true;
            }
        }

        return false;
    }

    private function hasForeignKey(string $table, string $name): bool
    {
        foreach (Schema::getForeignKeys($table) as $foreignKey) {
            if (($foreignKey['name'] ?? null) === $name) {
                return true;
            }
        }

        return false;
    }
};
