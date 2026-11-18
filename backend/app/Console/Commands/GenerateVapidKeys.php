<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;
use Throwable;

/**
 * Prints a new VAPID key pair for push notifications. It does not edit
 * .env: replacing keys cancels every device's subscription, so that is
 * a deliberate step.
 */
#[Signature('ecomap:vapid-keys')]
#[Description('Generate a VAPID key pair for push notifications')]
class GenerateVapidKeys extends Command
{
    public function handle(): int
    {
        if (filled(config('services.webpush.public_key'))) {
            $this->warn('VAPID keys are already set. Replacing them stops push notifications on every subscribed device until each turns them on again.');
        }

        try {
            $keys = VAPID::createVapidKeys();
        } catch (Throwable $exception) {
            $this->error('OpenSSL could not create the keys: '.$exception->getMessage());
            // Windows PHP builds look for openssl.cnf in a folder that usually does not exist.
            $this->line('On Windows, set OPENSSL_CONF to the openssl.cnf in the extras\ssl folder next to php.exe and try again. Sending push notifications needs it too.');

            return self::FAILURE;
        }

        $this->line('Add these to backend/.env:');
        $this->newLine();
        $this->line('VAPID_PUBLIC_KEY='.$keys['publicKey']);
        $this->line('VAPID_PRIVATE_KEY='.$keys['privateKey']);

        return self::SUCCESS;
    }
}
