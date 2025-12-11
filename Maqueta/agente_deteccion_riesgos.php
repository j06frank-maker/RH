<?php
require_once 'config.php';

class AgenteDeteccionRiesgos {
    private $mysqli;
    
    public function __construct($mysqli) {
        $this->mysqli = $mysqli;
    }
    
    /**
     * Analiza una aplicación en busca de riesgos
     */
    public function analizar($id_aplicacion) {
        // Obtener datos de la aplicación
        $sql = "SELECT 
                    a.id_aplicacion,
                    c.nombre,
                    c.email,
                    c.telefono,
                    c.cv_path,
                    c.habilidades_tecnicas,
                    e.score_tecnico,
                    e.score_blando,
                    e.score_global
                FROM aplicaciones a
                JOIN candidatos c ON a.id_candidato = c.id
                LEFT JOIN evaluaciones e ON a.id_aplicacion = e.id_aplicacion
                WHERE a.id_aplicacion = ?";
        
        $stmt = $this->mysqli->prepare($sql);
        $stmt->bind_param("i", $id_aplicacion);
        $stmt->execute();
        $result = $stmt->get_result();
        $datos = $result->fetch_assoc();
        
        if (!$datos) {
            return ['success' => false, 'mensaje' => 'Aplicación no encontrada'];
        }
        
        $riesgos = [];
        $score_riesgo_total = 0;
        
        // 1. Detectar score muy bajo
        if ($datos['score_global'] && $datos['score_global'] < 30) {
            $riesgos[] = [
                'tipo' => 'informacion_sospechosa',
                'severidad' => 'alta',
                'descripcion' => 'Score de evaluación extremadamente bajo (' . $datos['score_global'] . '%)',
                'evidencia' => 'Score global: ' . $datos['score_global'] . '%'
            ];
            $score_riesgo_total += 40;
        }
        
        // 2. Detectar habilidades técnicas vacías o muy pocas
        if (empty($datos['habilidades_tecnicas']) || strlen(trim($datos['habilidades_tecnicas'])) < 3) {
            $riesgos[] = [
                'tipo' => 'inconsistencia',
                'severidad' => 'media',
                'descripcion' => 'Perfil con habilidades técnicas insuficientes o vacías',
                'evidencia' => 'Habilidades técnicas: ' . ($datos['habilidades_tecnicas'] ?: 'Vacío')
            ];
            $score_riesgo_total += 25;
        }
        
        // 3. Detectar información de contacto incompleta
        if (empty($datos['telefono']) || empty($datos['email'])) {
            $riesgos[] = [
                'tipo' => 'inconsistencia',
                'severidad' => 'baja',
                'descripcion' => 'Información de contacto incompleta',
                'evidencia' => 'Email: ' . ($datos['email'] ?: 'Vacío') . ', Teléfono: ' . ($datos['telefono'] ?: 'Vacío')
            ];
            $score_riesgo_total += 15;
        }
        
        // 4. Detectar CV no subido
        if (empty($datos['cv_path']) || !file_exists($datos['cv_path'])) {
            $riesgos[] = [
                'tipo' => 'inconsistencia',
                'severidad' => 'media',
                'descripcion' => 'CV no encontrado o no subido',
                'evidencia' => 'Ruta CV: ' . ($datos['cv_path'] ?: 'No especificada')
            ];
            $score_riesgo_total += 20;
        }
        
        // Guardar riesgos en base de datos
        foreach ($riesgos as $riesgo) {
            $sql_insert = "INSERT INTO riesgos_detectados 
                          (id_aplicacion, tipo_riesgo, severidad, descripcion, evidencia, score_riesgo) 
                          VALUES (?, ?, ?, ?, ?, ?)";
            $stmt_insert = $this->mysqli->prepare($sql_insert);
            $stmt_insert->bind_param("issssi", 
                $id_aplicacion, 
                $riesgo['tipo'], 
                $riesgo['severidad'], 
                $riesgo['descripcion'], 
                $riesgo['evidencia'],
                $score_riesgo_total
            );
            $stmt_insert->execute();
        }
        
        return [
            'success' => true,
            'riesgos_encontrados' => count($riesgos),
            'score_riesgo' => min($score_riesgo_total, 100),
            'riesgos' => $riesgos
        ];
    }
}
?>
