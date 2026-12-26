<?php

namespace AppConfig;

use PDO;
use PDOException;

class Database {
    private static ?PDO $db = null;

    public static function getConnection(): PDO {
        if (self::$db === null) {
            Env::load();

            $host = Env::require("DB_HOST");
            $port = Env::require("DB_PORT");
            $name = Env::require("DB_NAME");

            try {
                self::$db = new PDO(
                    "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
                    Env::require("DB_USER"),
                    Env::get("DB_PASS", ""),
                    [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        // Prepares reales: los valores nunca se interpolan en el SQL.
                        PDO::ATTR_EMULATE_PREPARES => false,
                    ]
                );
                // NOW()/CURDATE() tienen que coincidir con el "ahora" de PHP.
                self::$db->exec("SET time_zone = '" . date('P') . "'");
            } catch (\Throwable $th) {
                // El mensaje original puede incluir host y usuario: va como
                // previous (queda en el log) y no en el mensaje.
                throw new PDOException("Error al establecer la conexion con la base de datos", 0, $th);
            }
        }
        return self::$db;
    }
}
