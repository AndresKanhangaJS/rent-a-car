<?php

namespace App\Modules\Billing\Console;

use Illuminate\Console\Command;

/** Chave RSA para desenvolvimento e homologação. Em produção a chave é instalada pelo procedimento próprio (F3). */
class GenerateSigningKey extends Command
{
    protected $signature = 'billing:generate-key {--force : Substituir a chave existente}';

    protected $description = 'Gera a chave privada de assinatura dos documentos (desenvolvimento e homologação)';

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Em produção a chave é instalada pelo procedimento de instalação, não por este comando.');

            return self::FAILURE;
        }
        $path = (string) config('billing.signing_key_path');
        if (is_file($path) && ! $this->option('force')) {
            $this->info('A chave já existe. Use --force para a substituir (os documentos já emitidos deixam de se poder verificar).');

            return self::SUCCESS;
        }

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        if ($key === false || ! openssl_pkey_export($key, $pem)) {
            $this->error('Não foi possível gerar a chave.');

            return self::FAILURE;
        }
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0700, true);
        }
        file_put_contents($path, $pem);
        chmod($path, 0600);
        $this->info('Chave de assinatura criada.');

        return self::SUCCESS;
    }
}
