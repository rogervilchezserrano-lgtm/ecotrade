<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Support;

use PDO;

/**
 * PDO que admet transaccions "aniuades" amb SAVEPOINT.
 * El test obre la transaccio exterior i la desfa al final (rollback): aixi cada test parteix del seed
 * encara que els DAO facin servir enTransaccio() (que fa beginTransaction/commit).
 */
final class PdoAnidat extends PDO
{
    private int $fondaria = 0;

    public function beginTransaction(): bool
    {
        if ($this->fondaria === 0) {
            $ok = parent::beginTransaction();
        } else {
            $this->exec('SAVEPOINT sp_' . $this->fondaria);
            $ok = true;
        }
        $this->fondaria++;
        return $ok;
    }

    public function commit(): bool
    {
        $this->fondaria--;
        if ($this->fondaria === 0) {
            return parent::commit();
        }
        $this->exec('RELEASE SAVEPOINT sp_' . $this->fondaria);
        return true;
    }

    public function rollBack(): bool
    {
        $this->fondaria--;
        if ($this->fondaria === 0) {
            return parent::rollBack();
        }
        $this->exec('ROLLBACK TO SAVEPOINT sp_' . $this->fondaria);
        return true;
    }

    public function inTransaction(): bool
    {
        return $this->fondaria > 0;
    }
}
