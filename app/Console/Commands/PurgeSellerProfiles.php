<?php

namespace App\Console\Commands;

use App\Services\SellerProfileService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('seller-profiles:purge')]
#[Description('Efface les données de vendeurs pros gardées par obligation légale, une fois le délai échu')]
class PurgeSellerProfiles extends Command
{
    public function handle(SellerProfileService $profiles): int
    {
        $this->info("{$profiles->purgeExpired()} profil(s) vendeur effacé(s).");

        return self::SUCCESS;
    }
}
