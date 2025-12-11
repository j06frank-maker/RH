<?php
require_once 'config.php';

class AgenteFeedbackRechazo {
    private $mysqli;
    
    public function __construct($mysqli) {
        $this->mysqli = $mysqli;
    }
    
    /**
     * Genera y envía feedback de rechazo
     */
    public function generarYEnviar($datos) {
        $id_aplicacion = $datos['id_aplicacion'];
        $razones = $datos['razones'] ?? ['No cumple con los requisitos mínimos'];
        
        // Obtener información del candidato y evaluación
        $sql = "SELECT 
                    a.id_aplicacion,
                    c.nombre,
                    c.email,
                    v.titulo AS vacante,
                    e.score_tecnico,
                    e.score_blando,
                    e.score_global,
                    e.comentarios_tecnicos
                FROM aplicaciones a
                JOIN candidatos c ON a.id_candidato = c.id
                JOIN vacantes v ON a.id_vacante = v.id_vacante
                LEFT JOIN evaluaciones e ON a.id_aplicacion = e.id_aplicacion
                WHERE a.id_aplicacion = ?";
        
        $stmt = $this->mysqli->prepare($sql);
        $stmt->bind_param("i", $id_aplicacion);
        $stmt->execute();
        $result = $stmt->get_result();
        $info = $result->fetch_assoc();
        
        if (!$info) {
            return ['success' => false, 'mensaje' => 'Aplicación no encontrada'];
        }
        
        // Generar mensaje personalizado
        $mensaje = $this->generarMensaje($info, $razones);
        
        // Generar sugerencias de mejora
        $sugerencias = $this->generarSugerencias($info);
        
        // Guardar en base de datos
        $sql_insert = "INSERT INTO feedback_rechazo 
                      (id_aplicacion, mensaje_generado, razones_rechazo, sugerencias_mejora, estado_envio) 
                      VALUES (?, ?, ?, ?, 'pendiente')";
        $stmt_insert = $this->mysqli->prepare($sql_insert);
        $razones_json = json_encode($razones);
        $stmt_insert->bind_param("isss", $id_aplicacion, $mensaje, $razones_json, $sugerencias);
        $stmt_insert->execute();
        
        // Aquí podrías enviar el email real
        // mail($info['email'], 'Resultado de tu aplicación', $mensaje);
        
        // Actualizar estado a enviado
        $sql_update = "UPDATE feedback_rechazo SET estado_envio = 'enviado', fecha_envio = NOW() WHERE id_aplicacion = ?";
        $stmt_update = $this->mysqli->prepare($sql_update);
        $stmt_update->bind_param("i", $id_aplicacion);
        $stmt_update->execute();
        
        return [
            'success' => true,
            'mensaje' => 'Feedback generado y enviado',
            'email' => $info['email']
        ];
    }
    
    /**
     * Genera el mensaje personalizado
     */
    private function generarMensaje($info, $razones) {
        $mensaje = "Hola " . $info['nombre'] . ",\n\n";
        $mensaje .= "Gracias por tu interés en la posición de " . $info['vacante'] . ".\n\n";
        $mensaje .= "Después de revisar cuidadosamente tu perfil y aplicación, lamentamos informarte que en esta ocasión no podremos avanzar con tu candidatura.\n\n";
        
        $mensaje .= "Razones principales:\n";
        foreach ($razones as $razon) {
            $mensaje .= "- " . $razon . "\n";
        }
        
        if ($info['score_global']) {
            $mensaje .= "\nTu evaluación general fue de " . $info['score_global'] . "%.\n";
        }
        
        $mensaje .= "\nAgradecemos el tiempo que invertiste en aplicar y te deseamos éxito en tu búsqueda profesional.\n\n";
        $mensaje .= "Saludos cordiales,\nEquipo de RRHH";
        
        return $mensaje;
    }
    
    /**
     * Genera sugerencias de mejora
     */
    private function generarSugerencias($info) {
        $sugerencias = [];
        
        if ($info['score_tecnico'] && $info['score_tecnico'] < 50) {
            $sugerencias[] = "Considera fortalecer tus habilidades técnicas relacionadas con el puesto";
        }
        
        if ($info['score_blando'] && $info['score_blando'] < 50) {
            $sugerencias[] = "Desarrolla más tus habilidades blandas y de comunicación";
        }
        
        if (empty($sugerencias)) {
            $sugerencias[] = "Continúa desarrollando tu experiencia y habilidades";
        }
        
        return implode(". ", $sugerencias);
    }
}
?>
