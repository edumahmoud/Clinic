<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The centre is «مركز نعمة لطب الأسنان», not «عيادة النور».
 *
 * A name in the seed is a name for new installations only; the rows already stored keep
 * the name they were created with until something changes them, and a patient reading a
 * booking confirmation should see the clinic's real name.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('providers')
            ->where('display_name', 'عيادة النور')
            ->update(['display_name' => 'مركز نعمة لطب الأسنان', 'legal_name' => 'مركز نعمة لطب الأسنان']);
    }

    public function down(): void
    {
        DB::table('providers')
            ->where('display_name', 'مركز نعمة لطب الأسنان')
            ->update(['display_name' => 'عيادة النور', 'legal_name' => 'عيادة النور']);
    }
};
