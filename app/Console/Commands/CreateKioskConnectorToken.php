<?php

namespace App\Console\Commands;

use App\Services\KioskConnectorToken;
use Illuminate\Console\Command;

class CreateKioskConnectorToken extends Command
{
    protected $signature = 'qms:kiosk-token {--rotate : Gantikan token kiosk Surface yang sedia ada}';

    protected $description = 'Jana token peranti untuk Surface USB Kiosk Connector';

    public function handle(KioskConnectorToken $tokens): int
    {
        if ($tokens->exists() && ! $this->option('rotate')) {
            $this->error('Token kiosk telah wujud. Gunakan --rotate hanya selepas Surface dikemas kini dengan token baharu.');

            return self::FAILURE;
        }

        $token = $tokens->generate();
        $this->warn('Salin token ini ke config.json Surface sekarang. Ia tidak boleh dipaparkan semula.');
        $this->line($token);

        return self::SUCCESS;
    }
}
