<?php

namespace App\Modules\Core\Bi;

/**
 * Contrato que cada módulo implementa para expor os próprios indicadores. O painel central só organiza as seções
 * dos providers cujo módulo está habilitado e cuja permissão de leitura o usuário possui; o provider nunca é
 * chamado fora dessas condições e só consulta tabelas de outro módulo por meio de `BiContext::integrates()`.
 */
interface BiProvider
{
    /** Identificador do módulo no catálogo (`platform_modules.identifier`). */
    public function module(): string;

    public function title(): string;

    /** Permissão exigida para ver os indicadores do módulo. */
    public function permission(): string;

    /** Página operacional do módulo, para os links dos indicadores. */
    public function href(): string;

    public function section(BiContext $context): BiSection;
}
