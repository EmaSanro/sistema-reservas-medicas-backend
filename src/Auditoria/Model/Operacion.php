<?php
namespace App\Auditoria\Model;

/**
 * Catalogo de todo lo que se audita. El valor es lo que queda guardado: no
 * cambiarlo una vez en uso, o el historial deja de poder filtrarse.
 */
enum Operacion: string {
    case SESION_INICIO = 'sesion.inicio';
    case SESION_FALLIDA = 'sesion.fallida';

    case USUARIO_REGISTRO = 'usuario.registro';
    case USUARIO_ALTA = 'usuario.alta';
    case USUARIO_ACTUALIZACION = 'usuario.actualizacion';
    case USUARIO_BAJA = 'usuario.baja';
    case USUARIO_REACTIVACION = 'usuario.reactivacion';
    case USUARIO_PASSWORD_TEMPORAL = 'usuario.password_temporal';
    case USUARIO_PASSWORD_CAMBIADA = 'usuario.password_cambiada';
    case PACIENTE_CONSULTA = 'paciente.consulta';

    case RESERVA_CREACION = 'reserva.creacion';
    case RESERVA_ACTUALIZACION = 'reserva.actualizacion';
    case RESERVA_CANCELACION = 'reserva.cancelacion';

    case CONSULTORIO_CREACION = 'consultorio.creacion';
    case CONSULTORIO_ACTUALIZACION = 'consultorio.actualizacion';
    case CONSULTORIO_ELIMINACION = 'consultorio.eliminacion';

    case NOTA_CONSULTA = 'nota.consulta';
    case NOTA_CREACION = 'nota.creacion';
    case NOTA_ACTUALIZACION = 'nota.actualizacion';
    case ADJUNTO_CARGA = 'adjunto.carga';
    case ADJUNTO_DESCARGA = 'adjunto.descarga';
    case ADJUNTO_ELIMINACION = 'adjunto.eliminacion';

    case CORREO_ENVIO = 'correo.envio';
    case RECORDATORIO_ENVIO = 'recordatorio.envio';
    case CONFIGURACION_CONTACTO = 'configuracion.contacto';
    case CONFIGURACION_SMTP = 'configuracion.smtp';

    /** Sobre que tipo de registro actua: es la primera parte del valor. */
    public function entidad(): string {
        return match ($this) {
            self::SESION_INICIO, self::SESION_FALLIDA, self::PACIENTE_CONSULTA => 'usuario',
            self::RECORDATORIO_ENVIO => 'reserva',
            default => explode('.', $this->value)[0],
        };
    }

    /** @return list<string> */
    public static function valores(): array {
        return array_map(static fn(self $o): string => $o->value, self::cases());
    }
}
