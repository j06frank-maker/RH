<?php
require_once 'config.php';

class AgenteOrquestador {
    private $mysqli;
    
    public function __construct($mysqli) {
        $this->mysqli = $mysqli;
    }
    
    /**
     * Ejecuta un agente específico
     * @param string $nombre_agente Nombre del agente ('segmentacion', 'deteccion_riesgos', etc.)
     * @param array $datos Datos necesarios para el agente
     * @return array Resultado de la ejecución
     */
    public function ejecutarAgente($nombre_agente, $datos = []) {
        $id_log = $this->registrarInicio($nombre_agente, $datos);
        $resultado = ['success' => false, 'mensaje' => ''];
        
        try {
            switch($nombre_agente) {
                case 'segmentacion':
                    $resultado = $this->ejecutarSegmentacion($datos);
                    break;
                    
                case 'deteccion_riesgos':
                    $resultado = $this->ejecutarDeteccionRiesgos($datos);
                    break;
                    
                case 'calendarizacion':
                    $resultado = $this->ejecutarCalendarizacion($datos);
                    break;
                    
                case 'feedback_rechazo':
                    $resultado = $this->ejecutarFeedbackRechazo($datos);
                    break;
                case 'validacion_proceso':
                        require_once 'agente_validacion_proceso.php';
                        $agente = new AgenteValidacionProceso($this->mysqli);
                        return $agente->validar($datos['id_aplicacion']);
                        
                case 'seguimiento_ingreso':
                        require_once 'agente_seguimiento_ingreso.php';
                        $agente = new AgenteSeguimientoIngreso($this->mysqli);
                        $accion = $datos['accion'] ?? 'iniciar';
                        if ($accion === 'iniciar') {
                            return $agente->iniciarOnboarding($datos['id_aplicacion'], $datos['fecha_ingreso'] ?? null);
                        }
                        if ($accion === 'actualizar_tarea') {
                            return $agente->actualizarTarea($datos['id_aplicacion'], $datos['tarea_nombre'], $datos['nuevo_estado']);
                        }
                        return ['success' => false, 'mensaje' => 'Acción no reconocida'];
                    
                default:
                    throw new Exception("Agente '$nombre_agente' no reconocido");
            }
            
            $this->registrarFin($id_log, 'completado', $resultado);
            return $resultado;
            
        } catch (Exception $e) {
            $this->registrarFin($id_log, 'error', ['error' => $e->getMessage()], $e->getMessage());
            return ['success' => false, 'mensaje' => $e->getMessage()];
        }
    }
    
    /**
     * Registra el inicio de ejecución de un agente
     */
    private function registrarInicio($nombre_agente, $datos) {
        $id_aplicacion = $datos['id_aplicacion'] ?? null;
        $sql = "INSERT INTO log_agentes (id_aplicacion, agente_nombre, estado, datos_entrada) 
                VALUES (?, ?, 'procesando', ?)";
        $stmt = $this->mysqli->prepare($sql);
        $datos_json = json_encode($datos);
        $stmt->bind_param("iss", $id_aplicacion, $nombre_agente, $datos_json);
        $stmt->execute();
        return $stmt->insert_id;
    }
    
    /**
     * Registra el fin de ejecución de un agente
     */
    private function registrarFin($id_log, $estado, $resultado, $error = null) {
        $sql = "UPDATE log_agentes 
                SET estado = ?, datos_salida = ?, fecha_fin = NOW(), error_mensaje = ? 
                WHERE id_log = ?";
        $stmt = $this->mysqli->prepare($sql);
        $resultado_json = json_encode($resultado);
        $stmt->bind_param("sssi", $estado, $resultado_json, $error, $id_log);
        $stmt->execute();
    }
    
    /**
     * Ejecuta el agente de segmentación
     */
    private function ejecutarSegmentacion($datos) {
        $id_aplicacion = $datos['id_aplicacion'];
        
        // Incluir el archivo de procesamiento de fit
        define('INTERNAL_CALL', true);
        $_POST['id_aplicacion'] = $id_aplicacion;
        
        ob_start(); // Capturar salida
        include 'procesar_fit.php';
        ob_end_clean();
        
        // Obtener la clasificación del fit
        $sql = "SELECT score_global, clasificacion_fit FROM evaluaciones WHERE id_aplicacion = ?";
        $stmt = $this->mysqli->prepare($sql);
        $stmt->bind_param("i", $id_aplicacion);
        $stmt->execute();
        $result = $stmt->get_result();
        $evaluacion = $result->fetch_assoc();
        
        return [
            'success' => true,
            'score_global' => $evaluacion['score_global'] ?? 0,
            'clasificacion' => $evaluacion['clasificacion_fit'] ?? null
        ];
    }
    
    /**
     * Ejecuta el agente de detección de riesgos
     */
    private function ejecutarDeteccionRiesgos($datos) {
        require_once 'agente_deteccion_riesgos.php';
        $agente = new AgenteDeteccionRiesgos($this->mysqli);
        return $agente->analizar($datos['id_aplicacion']);
    }
    
    /**
     * Ejecuta el agente de calendarización
     */
    private function ejecutarCalendarizacion($datos) {
        require_once 'agente_calendarizacion.php';
        $agente = new AgenteCalendarizacion($this->mysqli);
        return $agente->procesar($datos);
    }
    
    /**
     * Ejecuta el agente de feedback de rechazo
     */
    private function ejecutarFeedbackRechazo($datos) {
        require_once 'agente_feedback_rechazo.php';
        $agente = new AgenteFeedbackRechazo($this->mysqli);
        return $agente->generarYEnviar($datos);
    }
}
?>
