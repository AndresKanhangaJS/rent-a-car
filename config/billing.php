<?php

/*
 * Facturação electrónica (ADR 007, spec Facturação F13). A produção exige `agt_enabled` e aprovação explícita.
 * As chaves privadas ficam em ficheiros do servidor fora do repositório e da BD; aqui só o caminho.
 */
return [
    'environment' => env('BILLING_ENVIRONMENT', 'homologation'),

    'agt_enabled' => (bool) env('BILLING_AGT_ENABLED', false),

    'signing_key_path' => env('BILLING_SIGNING_KEY_PATH') ?: storage_path('app/private/billing/signing-key.pem'),

    'signing_key_passphrase' => env('BILLING_SIGNING_KEY_PASSPHRASE') ?: null,

    // Versão da chave impressa no documento e guardada em `hash_control` [validar formato].
    'key_version' => env('BILLING_KEY_VERSION', '1'),
];
