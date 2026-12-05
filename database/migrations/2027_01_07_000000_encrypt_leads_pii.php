<?php

use App\Services\LeadBlindIndex;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ENCRYPTED_COLUMNS = [
        'full_name',
        'email',
        'phone',
        'budget_range',
        'preferred_location',
    ];

    private const HASHED_COLUMNS = [
        'full_name' => 'full_name_hash',
        'email' => 'email_hash',
        'phone' => 'phone_hash',
    ];

    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table): void {
            $table->text('full_name')->change();
            $table->text('email')->nullable()->change();
            $table->text('phone')->change();
            $table->text('budget_range')->nullable()->change();
            $table->text('preferred_location')->nullable()->change();

            $table->char('full_name_hash', 64)->nullable();
            $table->char('email_hash', 64)->nullable();
            $table->char('phone_hash', 64)->nullable();

            $table->index('full_name_hash');
            $table->index('email_hash');
            $table->index('phone_hash');
        });

        $this->encryptAndIndexExistingLeads();
    }

    public function down(): void
    {
        $this->decryptExistingLeads();

        Schema::table('leads', function (Blueprint $table): void {
            $table->dropIndex(['full_name_hash']);
            $table->dropIndex(['email_hash']);
            $table->dropIndex(['phone_hash']);
            $table->dropColumn(['full_name_hash', 'email_hash', 'phone_hash']);
        });

        Schema::table('leads', function (Blueprint $table): void {
            $table->string('full_name')->change();
            $table->string('email')->nullable()->change();
            $table->string('phone')->change();
            $table->string('budget_range')->nullable()->change();
            $table->string('preferred_location')->nullable()->change();
        });
    }

    private function encryptAndIndexExistingLeads(): void
    {
        $index = app(LeadBlindIndex::class);

        DB::table('leads')
            ->select(['id', ...self::ENCRYPTED_COLUMNS])
            ->chunkById(200, function ($leads) use ($index): void {
                foreach ($leads as $lead) {
                    $updates = [];

                    foreach (self::ENCRYPTED_COLUMNS as $column) {
                        $value = $lead->{$column};

                        if ($value === null || $value === '') {
                            continue;
                        }

                        $encrypted = $this->isEncrypted($value);
                        $plaintext = $encrypted ? Crypt::decryptString($value) : $value;

                        if (! $encrypted) {
                            $updates[$column] = Crypt::encryptString($value);
                        }

                        if (array_key_exists($column, self::HASHED_COLUMNS)) {
                            $updates[self::HASHED_COLUMNS[$column]] = match ($column) {
                                'full_name' => $index->name($plaintext),
                                'email' => $index->email($plaintext),
                                'phone' => $index->phone($plaintext),
                            };
                        }
                    }

                    if ($updates !== []) {
                        DB::table('leads')->where('id', $lead->id)->update($updates);
                    }
                }
            });
    }

    private function decryptExistingLeads(): void
    {
        DB::table('leads')
            ->select(['id', ...self::ENCRYPTED_COLUMNS])
            ->chunkById(200, function ($leads): void {
                foreach ($leads as $lead) {
                    $updates = [];

                    foreach (self::ENCRYPTED_COLUMNS as $column) {
                        $value = $lead->{$column};

                        if ($value === null || $value === '') {
                            continue;
                        }

                        try {
                            $updates[$column] = Crypt::decryptString($value);
                        } catch (DecryptException) {
                            // Value is already plaintext.
                        }
                    }

                    if ($updates !== []) {
                        DB::table('leads')->where('id', $lead->id)->update($updates);
                    }
                }
            });
    }

    private function isEncrypted(string $value): bool
    {
        try {
            Crypt::decryptString($value);

            return true;
        } catch (DecryptException) {
            return false;
        }
    }
};
