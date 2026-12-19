<?php

namespace App\Modules\Billing\Domain\Exceptions;

use RuntimeException;

/** Falta algo para emitir (série, emitente, NIF, chave...): o documento fica em «a facturar manualmente» (RF-16). */
final class CannotIssue extends RuntimeException {}
