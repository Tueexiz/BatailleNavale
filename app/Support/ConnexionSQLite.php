<?php

namespace App\Support;

use Illuminate\Database\SQLiteConnection;

/**
 * SQLite n'accepte qu'une écriture à la fois. Une transaction qui commence par LIRE puis veut écrire
 * échoue aussitôt (« database is locked ») si un autre joueur écrit. En demandant le droit d'écrire
 * dès le début, elle attend simplement son tour. (WHERE 0 : aucune ligne n'est touchée.)
 */
class ConnexionSQLite extends SQLiteConnection
{
    protected function createTransaction()
    {
        parent::createTransaction();

        if ($this->transactions === 0) {
            $this->getPdo()->exec('DELETE FROM migrations WHERE 0');
        }
    }
}
