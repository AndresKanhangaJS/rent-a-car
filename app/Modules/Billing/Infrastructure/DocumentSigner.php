<?php

namespace App\Modules\Billing\Infrastructure;

use App\Modules\Billing\Domain\Exceptions\CannotIssue;
use OpenSSLAsymmetricKey;

/**
 * Assinatura e encadeamento (RN-05): RSA com SHA-256 (RS256) sobre a mensagem canónica, que inclui o hash do documento
 * anterior da mesma série. O resultado, em Base64, é o hash do documento. Mensagem e formato provisórios até à
 * especificação técnica da AGT (F2) `[validar campos assinados e formato]`. A chave privada vem de um ficheiro do
 * servidor (config `billing.signing_key_path`); nunca é registada em logs nem mensagens.
 */
class DocumentSigner
{
    private ?OpenSSLAsymmetricKey $key = null;

    /**
     * @param  array{document_date: string, issued_at: string, document_no: string, gross_total: string, previous_hash: string|null}  $fields
     */
    public static function message(array $fields): string
    {
        return implode(';', [$fields['document_date'], $fields['issued_at'], $fields['document_no'], $fields['gross_total'], $fields['previous_hash'] ?? '']);
    }

    public function sign(string $message): string
    {
        if (! openssl_sign($message, $signature, $this->key(), OPENSSL_ALGO_SHA256)) {
            throw new CannotIssue('Não foi possível assinar o documento. Contacte o suporte técnico.');
        }

        return base64_encode($signature);
    }

    public function verify(string $message, string $hash): bool
    {
        $signature = base64_decode($hash, true);
        $details = openssl_pkey_get_details($this->key());
        $public = $details === false ? false : openssl_pkey_get_public($details['key']);

        return $signature !== false && $public !== false && openssl_verify($message, $signature, $public, OPENSSL_ALGO_SHA256) === 1;
    }

    public function keyVersion(): string
    {
        return (string) config('billing.key_version', '1');
    }

    private function key(): OpenSSLAsymmetricKey
    {
        if ($this->key !== null) {
            return $this->key;
        }
        $path = (string) config('billing.signing_key_path');
        $pem = is_file($path) && is_readable($path) ? file_get_contents($path) : false;
        $key = $pem === false ? false : openssl_pkey_get_private($pem, config('billing.signing_key_passphrase'));
        if ($key === false) {
            // Sem o caminho nem detalhes na mensagem (segredos fora de logs).
            throw new CannotIssue('A chave de assinatura dos documentos não está disponível. Contacte o suporte técnico.');
        }

        return $this->key = $key;
    }
}
