<?php

namespace Database\Seeders;

use App\Services\EditorialAccessProvisioner;
use Illuminate\Database\Seeder;

class EditorialAccessSeeder extends Seeder
{
    public function run(EditorialAccessProvisioner $provisioner): void
    {
        $provisioner->provision();
    }
}
