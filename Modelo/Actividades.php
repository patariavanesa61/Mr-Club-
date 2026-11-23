<?php
require_once __DIR__ . '/../Config/conexion.php';

class Actividades {
    private $conexion;

    public function __construct() {
        $conexionDB = new Conexion();
        $this->conexion = $conexionDB->conectar();
    }

    public function obtenerActividades(int $idAsociado = 0): array {
        $sql = "SELECT
                    a.idActividad,
                    a.nombreActividad,
                    a.fechaEvento,
                    a.municipio,
                    a.totalRecaudado,
                    COUNT(aa.idParticipacion) AS totalInscritos,
                    MAX(CASE WHEN aa.idAsociado = :idAsociado THEN 1 ELSE 0 END) AS estaInscrito
                FROM actividades a
                LEFT JOIN actividades_asociado aa ON a.idActividad = aa.idActividad
                GROUP BY a.idActividad, a.nombreActividad, a.fechaEvento, a.municipio, a.totalRecaudado
                ORDER BY a.fechaEvento ASC, a.idActividad DESC";

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute([":idAsociado" => $idAsociado]);
        $filas = $consulta->fetchAll(PDO::FETCH_ASSOC);

        return array_map(function ($fila) {
            return [
                "idActividad"     => (int)$fila["idActividad"],
                "nombreActividad" => $fila["nombreActividad"],
                "fechaEvento"     => $fila["fechaEvento"],
                "municipio"       => $fila["municipio"],
                "totalRecaudado"  => $fila["totalRecaudado"] !== null ? (float)$fila["totalRecaudado"] : null,
                "totalInscritos"  => (int)$fila["totalInscritos"],
                "inscrito"        => ((int)$fila["estaInscrito"]) === 1
            ];
        }, $filas);
    }

    public function guardar($datos) {
        $sql = "INSERT INTO actividades (nombreActividad, fechaEvento, municipio, totalRecaudado)
                VALUES (:nombreActividad, :fechaEvento, :municipio, :totalRecaudado)";
        $consulta = $this->conexion->prepare($sql);
        return $consulta->execute([
            ":nombreActividad" => $datos['nombreActividad'],
            ":fechaEvento"     => $datos['fechaEvento'],
            ":municipio"       => $datos['municipio'],
            ":totalRecaudado"  => $datos['totalRecaudado']
        ]);
    }

    public function eliminar($idActividad) {
        $sql = "DELETE FROM actividades WHERE idActividad = :idActividad";
        $consulta = $this->conexion->prepare($sql);
        $consulta->execute([':idActividad' => $idActividad]);
        return $consulta->rowCount() > 0;
    }

    public function editar($datos) {
        $sql = "UPDATE actividades
                SET nombreActividad = :nombreActividad,
                    fechaEvento = :fechaEvento,
                    municipio = :municipio,
                    totalRecaudado = :totalRecaudado
                WHERE idActividad = :idActividad";
        $consulta = $this->conexion->prepare($sql);
        $consulta->execute([
            ":nombreActividad" => $datos['nombreActividad'],
            ":fechaEvento"     => $datos['fechaEvento'],
            ":municipio"       => $datos['municipio'],
            ":totalRecaudado"  => $datos['totalRecaudado'],
            ":idActividad"     => $datos['idActividad']
        ]);

        if ($consulta->rowCount() > 0) {
            return true;
        }

        $verificar = $this->conexion->prepare("SELECT 1 FROM actividades WHERE idActividad = :idActividad");
        $verificar->execute([':idActividad' => $datos["idActividad"]]);

        return (bool)$verificar->fetchColumn();
    }
}