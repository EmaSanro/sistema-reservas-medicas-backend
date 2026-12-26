#!/usr/bin/env bash
# Suite end-to-end de la API contra el stack de docker compose.
#
#   E2E_RESET_DB=1 bash tests/e2e/run.sh
#
# ATENCION: recrea la base de datos del stack (DROP + CREATE + fixtures).
# Por eso exige E2E_RESET_DB=1: no la corras contra una base con datos reales.
#
# Mientras corre, el contenedor app usa docker-compose.test.yml: el correo va a
# un receptor local y nunca se envia nada de verdad. Al terminar se restaura.
set -u

BASE="${BASE:-http://localhost:8080/api}"
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
E2E="$ROOT/tests/e2e"
TMP="$(mktemp -d)"

# Credencial solo de prueba: existe unicamente en los fixtures de esta suite.
PASSWORD_PRUEBA="Prueba1234"

if [ "${E2E_RESET_DB:-0}" != "1" ]; then
    echo "Esta suite BORRA y recrea la base del stack. Corré: E2E_RESET_DB=1 bash tests/e2e/run.sh" >&2
    exit 2
fi

cd "$ROOT" || exit 2
export MSYS_NO_PATHCONV=1 # Git Bash: que no reescriba las rutas que van al contenedor
trap 'rm -rf "$TMP"; docker compose up -d app >/dev/null 2>&1' EXIT
ruta() { if command -v cygpath >/dev/null 2>&1; then cygpath -m "$1"; else echo "$1"; fi; }
mysql_stack() { docker compose exec -T db mysql -uroot -proot --default-character-set=utf8mb4 "$@" 2>/dev/null; }

echo "== Preparando el stack (correo a un receptor local)"
docker compose -f docker-compose.yml -f docker-compose.test.yml up -d app >/dev/null 2>&1 || { echo "No se pudo levantar app" >&2; exit 2; }
for _ in $(seq 1 30); do
    curl -s -o /dev/null "$BASE/profesionales" && break
    sleep 1
done
docker compose exec -d app php tests/e2e/smtp_sink.php /tmp/smtp-sink
correos_recibidos() { docker compose exec -T app sh -c 'cat /tmp/smtp-sink/*.eml 2>/dev/null' | tr -d '\r'; }

echo "== Preparando la base de datos"
HASH=$(docker compose exec -T app php -r "echo password_hash('$PASSWORD_PRUEBA', PASSWORD_BCRYPT);")
mysql_stack < "$ROOT/init-db/sistema-reservas_create.sql" || { echo "No se pudo crear el schema" >&2; exit 2; }
sed "s|__HASH__|$HASH|g" "$E2E/fixtures.sql" | mysql_stack || { echo "No se pudieron cargar los fixtures" >&2; exit 2; }

FALLOS=0
TOTAL=0

# pedir METODO RUTA [TOKEN] [BODY_JSON] -> deja el status en $STATUS y el cuerpo en $BODY
pedir() {
    local args=(-s -X "$1" "$BASE$2" -w '\n%{http_code}')
    [ -n "${3:-}" ] && args+=(-H "Authorization: Bearer $3")
    if [ -n "${4:-}" ]; then
        printf '%s' "$4" > "$TMP/body.json"
        args+=(-H 'Content-Type: application/json' --data-binary "@$(ruta "$TMP/body.json")")
    fi
    local out; out=$(curl "${args[@]}")
    STATUS="${out##*$'\n'}"; BODY="${out%$'\n'*}"
}

# esperar STATUS "descripcion" METODO RUTA [TOKEN] [BODY_JSON] [texto que debe aparecer en la respuesta]
esperar() {
    local esperado="$1" descripcion="$2"; shift 2
    pedir "$1" "$2" "${3:-}" "${4:-}"
    verificar "$esperado" "$descripcion" "${5:-}"
}

verificar() {
    TOTAL=$((TOTAL + 1))
    if [ "$STATUS" != "$1" ] || { [ -n "${3:-}" ] && [[ "$BODY" != *"$3"* ]]; }; then
        FALLOS=$((FALLOS + 1))
        echo "  FALLO  $2 -> esperaba $1${3:+ con '$3'}, llegó $STATUS: ${BODY:0:200}"
    else
        echo "  ok     $2"
    fi
}

# subir STATUS "descripcion" METODO RUTA TOKEN [texto esperado] -- args extra de curl (-F ...)
subir() {
    local esperado="$1" descripcion="$2" metodo="$3" path="$4" token="$5" texto="$6"; shift 6
    local out; out=$(curl -s -X "$metodo" "$BASE$path" -H "Authorization: Bearer $token" -w '\n%{http_code}' "$@")
    STATUS="${out##*$'\n'}"; BODY="${out%$'\n'*}"
    verificar "$esperado" "$descripcion" "$texto"
}

login() {
    pedir POST /auth/login "" "{\"email\":\"$1\",\"password\":\"$PASSWORD_PRUEBA\"}"
    echo "$BODY" | sed -E 's/.*"token":"([^"]+)".*/\1/'
}

PAC=$(login paciente1@test.local); PAC2=$(login paciente2@test.local)
PROF=$(login prof1@test.local);    PROF2=$(login prof2@test.local)
ADMIN=$(login admin@test.local)
DIA=$(date -d "+5 days" +%Y-%m-%d 2>/dev/null || date -v+5d +%Y-%m-%d)

echo "== Autenticación"
esperar 401 "login con password incorrecta"               POST /auth/login "" '{"email":"paciente1@test.local","password":"Incorrecta1"}'
esperar 401 "login de un email inexistente (misma respuesta)" POST /auth/login "" '{"email":"nadie@test.local","password":"Incorrecta1"}'
esperar 401 "login de una cuenta dada de baja"            POST /auth/login "" "{\"email\":\"inactivo@test.local\",\"password\":\"$PASSWORD_PRUEBA\"}" '"code":"USUARIO_INACTIVO"'
pedir POST /auth/login "" '{"email":"inactivo@test.local","password":"Incorrecta1"}'
[[ "$BODY" == *"USUARIO_INACTIVO"* || "$BODY" == *"contacto"* ]] && STATUS="filtra el estado"
verificar 401 "password incorrecta de una cuenta inactiva no revela el estado" "credenciales proporcionadas son incorrectas"
esperar 400 "body que no es un objeto JSON"               POST /auth/login "" '"hola"' "objeto JSON"
esperar 400 "JSON mal formado"                            POST /auth/login "" '{"email":' "JSON válido"
esperar 400 "password con tipo inesperado (array)"        POST /auth/login "" '{"email":"a@b.com","password":["x"]}'
esperar 400 "telefono con tipo inesperado (array)"        POST /auth/login "" '{"telefono":["1"],"password":"x"}'
esperar 401 "/auth/me sin token"                          GET /auth/me
esperar 401 "/auth/me con token inválido"                 GET /auth/me "abc.def.ghi"
esperar 401 "token con alg=none"                          GET /auth/me "eyJhbGciOiJub25lIiwidHlwIjoiSldUIn0.eyJkYXRhIjp7ImlkIjo5LCJyb2wiOiJBZG1pbiIsImFjdGl2byI6dHJ1ZX0sImV4cCI6OTk5OTk5OTk5OX0."
esperar 200 "/auth/me devuelve el usuario del token"      GET /auth/me "$PROF" "" '"profesion":"Médico Clínico"'
esperar 404 "ruta inexistente responde JSON con message"  GET /no-existe "" "" '"message"'

STATUS=$(curl -s -o /dev/null -w '%{http_code}' "$BASE/auth/me" -H "authorization: bearer $PAC"); BODY=""
verificar 200 "el header Authorization no distingue mayúsculas"
STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X OPTIONS "$BASE/auth/login" -H "Origin: http://localhost:4200" -H "Access-Control-Request-Method: POST"); BODY=""
verificar 204 "preflight CORS"
BODY=$(curl -s -D - -o /dev/null "$BASE/profesionales" -H "Origin: http://evil.example"); STATUS=200
[[ "$BODY" == *"Access-Control-Allow-Origin"* ]] && STATUS=500
verificar 200 "un origen fuera de la lista no recibe headers CORS"

echo "== Sesión: el estado se verifica contra la base en cada request"
mysql_stack -e "UPDATE sistemareservas.usuario SET activo = 0 WHERE id = 2"
esperar 401 "usuario dado de baja con token vigente"      GET /reservas/mis-reservas "$PAC2" "" '"code":"USUARIO_INACTIVO"'
esperar 401 "…y /auth/me tampoco lo deja pasar"            GET /auth/me "$PAC2" "" '"code":"USUARIO_INACTIVO"'
esperar 200 "…pero una ruta pública lo trata como anónimo" GET /profesionales "$PAC2"
mysql_stack -e "UPDATE sistemareservas.usuario SET activo = 1 WHERE id = 2; UPDATE sistemareservas.usuario SET rol = 'Paciente' WHERE id = 7"
esperar 403 "rol degradado: el token viejo pierde el acceso" GET /pacientes "$PROF2"
mysql_stack -e "UPDATE sistemareservas.usuario SET rol = 'Profesional' WHERE id = 7"

echo "== Pacientes"
esperar 201 "registro con ñ, tildes y nombre compuesto"   POST /pacientes "" '{"nombre":"María José","apellido":"Muñoz","email":"mj@test.local","telefono":"2914500100","password":"Abcdef12"}'
ID_REGISTRADO=$(echo "$BODY" | sed -E 's/^\{"id":([0-9]+).*/\1/')
esperar 409 "registro con email ya usado indica el campo" POST /pacientes "" '{"nombre":"Otra","apellido":"Persona","email":"mj@test.local","telefono":"2914500101","password":"Abcdef12"}' '"errors":{"email"'
esperar 400 "registro con nombre como array"              POST /pacientes "" '{"nombre":["a"],"apellido":"b","email":"x@test.local","telefono":"2914500102","password":"Abcdef12"}'
esperar 400 "registro con body que es una lista"          POST /pacientes "" '[1,2,3]'
esperar 422 "registro con password débil"                 POST /pacientes "" '{"nombre":"Juan","apellido":"Perez","email":"debil@test.local","telefono":"2914500103","password":"abcdefgh"}'
esperar 400 "registro con email más largo que la columna" POST /pacientes "" "{\"nombre\":\"Juan\",\"apellido\":\"Perez\",\"email\":\"$(printf 'a%.0s' {1..60})@$(printf 'b%.0s' {1..60}).$(printf 'c%.0s' {1..60}).com\",\"telefono\":\"2914500104\",\"password\":\"Abcdef12\"}"
esperar 403 "un paciente no lista pacientes"              GET /pacientes "$PAC"
esperar 200 "un profesional lista pacientes"              GET "/pacientes?limit=2" "$PROF"
esperar 200 "el admin ve a todos los pacientes"           GET /pacientes "$ADMIN" "" '"total":4'
esperar 200 "prof1 ve solo a sus pacientes (confirmada y completada)" GET /pacientes "$PROF" "" '"total":2'
esperar 200 "prof2 no ve a quien solo tiene una cancelada" GET /pacientes "$PROF2" "" '"total":1'
esperar 200 "un filtro no saca pacientes ajenos"          GET "/pacientes?email=paciente1" "$PROF2" "" '"total":0'
esperar 200 "prof1 consulta a un paciente suyo"           GET /pacientes/1 "$PROF"
esperar 200 "prof2 consulta a un paciente suyo"           GET /pacientes/2 "$PROF2"
esperar 404 "paciente no atendido: 404 como si no existiera" GET /pacientes/1 "$PROF2"
esperar 404 "paciente recién registrado sin reservas"     GET "/pacientes/$ID_REGISTRADO" "$PROF"
esperar 200 "el admin consulta a cualquier paciente"      GET "/pacientes/$ID_REGISTRADO" "$ADMIN"
esperar 400 "filtro con valor array"                      GET "/pacientes?nombre[]=a" "$PROF"
esperar 400 "filtro fuera de la lista blanca"             GET "/pacientes?password=x" "$PROF"
esperar 403 "un paciente no edita a otro (IDOR)"          PATCH /pacientes/2 "$PAC" '{"nombre":"Hack"}'
esperar 200 "un paciente edita sus datos"                 PATCH /pacientes/1 "$PAC" '{"nombre":"Lucía Belén"}' "Lucía Belén"
esperar 200 "rol/activo/password en el body se ignoran"   PATCH /pacientes/1 "$PAC" '{"rol":"Admin","activo":false}' '"activo":true'
esperar 200 "…y el rol sigue siendo Paciente"             GET /auth/me "$PAC" "" '"rol":"Paciente"'
esperar 409 "teléfono de otro usuario"                    PATCH /pacientes/1 "$PAC" '{"telefono":"2914500002"}'

echo "== Profesionales"
esperar 200 "listado público solo muestra activos"        GET /profesionales "" "" '"total":2'
esperar 200 "el admin ve también los dados de baja"       GET /profesionales "$ADMIN" "" '"total":3'
esperar 403 "un profesional no edita a otro (IDOR)"       PATCH /profesionales/7 "$PROF" '{"profesion":"Hacker"}'
esperar 403 "…ni averigua qué ids existen"                PATCH /profesionales/999 "$PROF" '{"profesion":"Hacker"}'
esperar 200 "un profesional edita su perfil"              PATCH /profesionales/6 "$PROF" '{"nombre":"Juan Carlos"}'

echo "== Perfil público de un profesional"
esperar 200 "un anónimo ve el perfil de un profesional activo" GET /profesionales/6 "" "" '"profesion":"Médico Clínico"'
esperar 404 "…pero no el de uno dado de baja"            GET /profesionales/8
esperar 200 "el admin ve también al dado de baja"         GET /profesionales/8 "$ADMIN"
esperar 200 "el consultorio trae los horarios separados"  GET /consultorios/1 "" "" '"horario_apertura":"08:00","horario_cierre":"16:00"'

echo "== Consultorios"
esperar 403 "un paciente no crea consultorios"            POST /consultorios "$PAC" '{}'
esperar 409 "un profesional no tiene dos consultorios"    POST /consultorios "$PROF" '{"direccion":"Calle Falsa 123","ciudad":"Tandil","horario_apertura":"09:00","horario_cierre":"18:00"}' "ya tiene un consultorio"
esperar 404 "admin asigna a un profesional inexistente"   POST /consultorios "$ADMIN" '{"direccion":"Calle Admin 1","ciudad":"Tandil","horario_apertura":"09:00","horario_cierre":"18:00","idProfesional":999}'
esperar 201 "dirección con puntuación y ciudad con ñ"     POST /consultorios "$ADMIN" '{"direccion":"Av. España 123, Of. 4","ciudad":"Cañuelas","horario_apertura":"09:00","horario_cierre":"18:00"}'
esperar 400 "horario con tipo inesperado"                 POST /consultorios "$ADMIN" '{"direccion":"Calle 1","ciudad":"Tandil","horario_apertura":["09:00"],"horario_cierre":"18:00"}'
esperar 400 "horario invertido al crear"                  POST /consultorios "$ADMIN" '{"direccion":"Calle 2","ciudad":"Tandil","horario_apertura":"19:00","horario_cierre":"18:00"}'
esperar 403 "un profesional no edita un consultorio ajeno" PUT /consultorios/2 "$PROF" '{"ciudad":"Hack"}'
esperar 422 "actualización parcial que invierte el horario" PUT /consultorios/1 "$PROF" '{"horario_apertura":"23:00"}'
esperar 200 "…y el horario guardado no cambió"            GET /consultorios/1 "" "" '08:00 - 16:00'
esperar 403 "un profesional no borra un consultorio ajeno" DELETE /consultorios/2 "$PROF"
esperar 403 "…ni uno sin dueño"                           DELETE /consultorios/3 "$PROF"

echo "== Reservas"
esperar 201 "reservar un turno libre"                     POST /reservas "$PAC" "{\"idProfesional\":6,\"fecha_reserva\":\"$DIA 11:00:00\"}"
esperar 409 "el mismo turno para otro paciente"           POST /reservas "$PAC2" "{\"idProfesional\":6,\"fecha_reserva\":\"$DIA 11:00:00\"}"
esperar 400 "fecha con segundos (11:00:01)"               POST /reservas "$PAC2" "{\"idProfesional\":6,\"fecha_reserva\":\"$DIA 11:00:01\"}"
esperar 409 "turno superpuesto (11:15)"                   POST /reservas "$PAC2" "{\"idProfesional\":6,\"fecha_reserva\":\"$DIA 11:15\"}"
esperar 201 "turno contiguo (11:30)"                      POST /reservas "$PAC2" "{\"idProfesional\":6,\"fecha_reserva\":\"$DIA 11:30\"}"
esperar 409 "el paciente ya está ocupado a esa hora"      POST /reservas "$PAC" "{\"idProfesional\":7,\"fecha_reserva\":\"$DIA 11:00:00\"}"
esperar 422 "fuera del horario del consultorio"           POST /reservas "$PAC2" "{\"idProfesional\":6,\"fecha_reserva\":\"$DIA 03:00:00\"}"
esperar 422 "turno que termina después del cierre"        POST /reservas "$PAC2" "{\"idProfesional\":6,\"fecha_reserva\":\"$DIA 15:45:00\"}"
esperar 400 "fecha inexistente (31 de febrero)"           POST /reservas "$PAC2" '{"idProfesional":6,"fecha_reserva":"2099-02-31 10:00:00"}'
esperar 400 "fecha con tipo inesperado"                   POST /reservas "$PAC2" '{"idProfesional":6,"fecha_reserva":["x"]}'
esperar 400 "fecha en el pasado"                          POST /reservas "$PAC2" '{"idProfesional":6,"fecha_reserva":"2020-01-01 10:00:00"}'
esperar 404 "profesional inexistente o dado de baja"      POST /reservas "$PAC2" "{\"idProfesional\":8,\"fecha_reserva\":\"$DIA 12:00:00\"}"
esperar 201 "idPaciente/estado inyectados se ignoran"     POST /reservas "$PAC2" "{\"idProfesional\":7,\"idPaciente\":1,\"estado\":\"Completada\",\"fecha_reserva\":\"$DIA 13:00:00\"}" '"paciente":{"id":2'
esperar 403 "un profesional no modifica reservas ajenas (IDOR)" PATCH /reservas/1 "$PROF2" '{"estado":"Cancelada"}'
esperar 400 "estado inexistente"                          PATCH /reservas/1 "$PROF" '{"estado":"Hackeada"}'
esperar 400 "estado con tipo inesperado"                  PATCH /reservas/1 "$PROF" '{"estado":["x"]}'
esperar 422 "una reserva futura no se marca completada"   PATCH /reservas/1 "$PROF" '{"estado":"Completada"}'
esperar 409 "reprogramar a un turno ocupado"              PATCH /reservas/1 "$PROF" "{\"fecha_reserva\":\"$DIA 11:30:00\"}"
esperar 200 "reprogramar a un turno libre"                PATCH /reservas/1 "$PROF" "{\"fecha_reserva\":\"$DIA 12:00:00\"}"
esperar 200 "corregir completada -> no asistió"           PATCH /reservas/3 "$PROF" '{"estado":"No asistio"}'
esperar 403 "cancelar una reserva ajena"                  PUT /reservas/cancelar/2 "$PAC"
esperar 403 "cancelar una inexistente (misma respuesta)"  PUT /reservas/cancelar/9999 "$PAC"
esperar 200 "cancelar la propia con más de 24hs"          PUT /reservas/cancelar/1 "$PAC" "" "cancelada"
esperar 409 "cancelar dos veces"                          PUT /reservas/cancelar/1 "$PAC"
esperar 422 "una cancelada no se reabre"                  PATCH /reservas/1 "$PROF" '{"estado":"Confirmada"}'
esperar 201 "el turno cancelado vuelve a estar libre"     POST /reservas "$PAC2" "{\"idProfesional\":6,\"fecha_reserva\":\"$DIA 12:00:00\"}"

echo "== Disponibilidad"
esperar 401 "sin sesión no se consulta la agenda"         GET "/profesionales/6/disponibilidad?fecha=$DIA"
esperar 200 "agenda del día: turnos de 30 min en el horario" GET "/profesionales/6/disponibilidad?fecha=$DIA" "$PAC2" "" '"duracion_minutos":30'
esperar 200 "…el primer turno arranca a la apertura"      GET "/profesionales/6/disponibilidad?fecha=$DIA" "$PAC2" "" '"turnos":[{"hora":"08:00"'
esperar 200 "…el último termina al cierre"                GET "/profesionales/6/disponibilidad?fecha=$DIA" "$PAC2" "" '{"hora":"15:30","disponible":true}]'
esperar 200 "un turno tomado figura ocupado"              GET "/profesionales/6/disponibilidad?fecha=$DIA" "$PAC2" "" '{"hora":"11:30","disponible":false}'
esperar 200 "un turno libre figura disponible"            GET "/profesionales/6/disponibilidad?fecha=$DIA" "$PAC2" "" '{"hora":"14:00","disponible":true}'
# paciente2 tiene un turno con prof1 a las 11:30: ese horario se le muestra ocupado también con prof2.
esperar 200 "el paciente ve ocupado el horario de su otro turno" GET "/profesionales/7/disponibilidad?fecha=$DIA" "$PAC2" "" '{"hora":"11:30","disponible":false}'
esperar 200 "…otro paciente lo ve libre"                  GET "/profesionales/7/disponibilidad?fecha=$DIA" "$PAC" "" '{"hora":"11:30","disponible":true}'
esperar 400 "fecha en el pasado"                          GET "/profesionales/6/disponibilidad?fecha=2020-01-01" "$PAC"
esperar 400 "fecha inexistente"                           GET "/profesionales/6/disponibilidad?fecha=2099-02-31" "$PAC"
esperar 400 "fecha ausente"                               GET "/profesionales/6/disponibilidad" "$PAC"
esperar 400 "fecha con tipo inesperado"                   GET "/profesionales/6/disponibilidad?fecha[]=x" "$PAC"
esperar 404 "profesional dado de baja"                    GET "/profesionales/8/disponibilidad?fecha=$DIA" "$PAC"
mysql_stack -e "DELETE FROM sistemareservas.consultorio WHERE idprofesional = 7"
esperar 422 "profesional sin horario cargado"             GET "/profesionales/7/disponibilidad?fecha=$DIA" "$PAC"
mysql_stack -e "INSERT INTO sistemareservas.consultorio (id, direccion, ciudad, horario_apertura, horario_cierre, idprofesional) VALUES (2, 'Calle Moreno 780', 'Tres Arroyos', '09:00:00', '17:00:00', 7)"
esperar 200 "mis reservas: la más reciente primero"       GET /reservas/mis-reservas "$PAC2" "" '{"data":[{"idReserva":2,'

echo "== Reservas: concurrencia sobre el mismo turno"
printf '{"idProfesional":7,"fecha_reserva":"%s 15:00"}' "$DIA" > "$TMP/race.json"
for i in 1 2 3 4 5 6; do
    for token in "$PAC" "$PAC2"; do
        curl -s -o /dev/null -X POST "$BASE/reservas" -H "Authorization: Bearer $token" -H 'Content-Type: application/json' --data-binary "@$(ruta "$TMP/race.json")" &
    done
done
wait
BODY=$(mysql_stack -N -e "SELECT COUNT(*) FROM sistemareservas.reservas WHERE idprofesional = 7 AND fecha_reserva = '$DIA 15:00:00' AND estado = 'Confirmada'" | tr -d '[:space:]')
STATUS=$([ "$BODY" = "1" ] && echo 200 || echo 500)
verificar 200 "12 requests simultáneos dejan exactamente 1 reserva"
# Gana cualquiera de los dos pacientes: se libera para que lo que sigue no dependa del azar.
mysql_stack -e "UPDATE sistemareservas.reservas SET estado = 'Cancelada' WHERE idprofesional = 7 AND fecha_reserva = '$DIA 15:00:00'"

# El paciente cancela mientras el profesional reprograma: gana cualquiera de
# los dos, pero un turno cancelado no puede volver a quedar confirmado.
BODY=""
printf '{"fecha_reserva":"%s 16:00"}' "$DIA" > "$TMP/reprogramar.json"
for i in 1 2 3 4 5 6 7 8; do
    ID=$(mysql_stack -N -e "INSERT INTO sistemareservas.reservas (idprofesional, idpaciente, fecha_reserva, estado) SELECT idprofesional, idpaciente, '$DIA 13:00:00', 'Confirmada' FROM sistemareservas.reservas WHERE id = 1; SELECT LAST_INSERT_ID()" | tr -d '[:space:]')
    curl -s -o "$(ruta "$TMP/cancelar")" -X PUT "$BASE/reservas/cancelar/$ID" -H "Authorization: Bearer $PAC" &
    curl -s -o /dev/null -X PATCH "$BASE/reservas/$ID" -H "Authorization: Bearer $PROF" -H 'Content-Type: application/json' --data-binary "@$(ruta "$TMP/reprogramar.json")" &
    wait
    ESTADO=$(mysql_stack -N -e "SELECT estado FROM sistemareservas.reservas WHERE id = $ID; DELETE FROM sistemareservas.reservas WHERE id = $ID" | tr -d '[:space:]')
    grep -q 'cancelada!' "$TMP/cancelar" || BODY="$BODY sin-cancelar:$(cat "$TMP/cancelar")"
    [ "$ESTADO" = "Cancelada" ] || BODY="$BODY $ESTADO"
done
STATUS=$([ -z "$BODY" ] && echo 200 || echo 500)
verificar 200 "reprogramar a la vez que se cancela no revive el turno"
esperar 200 "una página enorme no rompe la consulta"      GET "/profesionales?page=9223372036854775807" "" "" '"data":[]'

echo "== Notas y adjuntos"
printf '%%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%%%EOF\n' > "$TMP/real.pdf"
printf '<html><script>alert(1)</script></html>' > "$TMP/falso.pdf"
printf '<?php echo 1;' > "$TMP/shell.php"
T=$(ruta "$TMP")
esperar 403 "un paciente no crea notas"                   POST /notas "$PAC" '{}'
esperar 403 "nota sobre una reserva de otro profesional"  POST /notas "$PROF2" '{"reserva_id":3,"motivo_visita":"Control","texto_nota":"x"}'
esperar 201 "crear nota por JSON (tildes y puntuación)"   POST /notas "$PROF" '{"reserva_id":3,"motivo_visita":"Dolor crónico, revisión","texto_nota":"Paciente estable."}'
esperar 400 "texto de la nota con tipo inesperado"        POST /notas "$PROF" '{"reserva_id":3,"motivo_visita":"Control","texto_nota":["x"]}'
esperar 400 "texto que no entra en la columna"            PUT /notas/1 "$PROF" "{\"texto_nota\":\"$(head -c 70000 /dev/zero | tr '\0' 'a')\"}"
esperar 403 "otro profesional no lee la nota (IDOR)"      GET /notas/1 "$PROF2"
esperar 403 "otro profesional no edita la nota"           PUT /notas/1 "$PROF2" '{"texto_nota":"hack"}'
subir 201 "crear nota por multipart con un PDF"           POST /notas "$PROF" '"nombre_original":"real.pdf"' -F reserva_id=3 -F motivo_visita=Estudios -F texto_nota=Adjunto -F "archivos[]=@$T/real.pdf;type=application/pdf"
subir 200 "agregar un adjunto por PUT"                    PUT /notas/1 "$PROF" '"adjuntosFallidos":[]' -F "archivos[]=@$T/real.pdf;type=application/pdf"
subir 200 "HTML disfrazado de PDF se rechaza"             PUT /notas/1 "$PROF" '"nombre":"falso.pdf"' -F "archivos[]=@$T/falso.pdf;type=application/pdf"
subir 200 "PHP declarado como PDF se rechaza"             PUT /notas/1 "$PROF" '"nombre":"shell.php"' -F "archivos[]=@$T/shell.php;type=application/pdf"
subir 200 "un nombre con ../ no escapa del storage"       PUT /notas/1 "$PROF" '"nombre_original":"evil.pdf"' -F "archivos=@$T/real.pdf;type=application/pdf;filename=../../public/evil.pdf"
STATUS=$(curl -s -o /dev/null -w '%{http_code}' "${BASE%/api}/evil.pdf"); BODY=""
verificar 404 "…y no quedó publicado en el DocumentRoot"
esperar 200 "el dueño descarga su adjunto"                GET /notas/2/archivos/1 "$PROF"
esperar 403 "otro profesional no descarga el adjunto (IDOR)" GET /notas/2/archivos/1 "$PROF2"
esperar 404 "un adjunto no se alcanza desde otra nota"    GET /notas/1/archivos/1 "$PROF"
esperar 403 "otro profesional no borra el adjunto"        DELETE /notas/2/archivos/1 "$PROF2"
esperar 204 "el dueño borra su adjunto"                   DELETE /notas/2/archivos/1 "$PROF"
esperar 404 "el adjunto borrado ya no existe"             GET /notas/2/archivos/1 "$PROF"

# Limpieza: los adjuntos restantes se borran por la API para no dejar archivos huerfanos en storage/.
esperar 204 "limpieza: adjunto 2"                         DELETE /notas/1/archivos/2 "$PROF"
esperar 204 "limpieza: adjunto 3"                         DELETE /notas/1/archivos/3 "$PROF"

echo "== /admin no existe para quien no es admin"
pedir GET /no-existe-esta-ruta; RUTA_INEXISTENTE="$STATUS $BODY"
VENCIDO=$(docker compose exec -T app php -r 'require "vendor/autoload.php"; AppConfig\Env::load(); echo Firebase\JWT\JWT::encode(["iat"=>time()-7200,"exp"=>time()-3600,"data"=>["id"=>(int)$argv[1]]], AppConfig\Env::require("SECRET_KEY"), "HS256");' 9)
VENCIDO_PAC=$(docker compose exec -T app php -r 'require "vendor/autoload.php"; AppConfig\Env::load(); echo Firebase\JWT\JWT::encode(["iat"=>time()-7200,"exp"=>time()-3600,"data"=>["id"=>(int)$argv[1]]], AppConfig\Env::require("SECRET_KEY"), "HS256");' 1)
for quien in anonimo basura paciente profesional paciente-vencido; do
    case $quien in
        anonimo) token="" ;; basura) token="abc.def.ghi" ;; paciente) token="$PAC" ;;
        profesional) token="$PROF" ;; paciente-vencido) token="$VENCIDO_PAC" ;;
    esac
    distintas=""
    for ruta_admin in "GET /admin" "GET /admin/metricas" "GET /admin/usuarios" "GET /admin/usuarios/1" "POST /admin/usuarios" \
        "POST /admin/usuarios/1/baja" "POST /admin/usuarios/1/password-temporal" "GET /admin/auditoria" "GET /admin/reservas" \
        "GET /admin/correos" "GET /admin/configuracion/smtp" "PUT /admin/configuracion/smtp" "DELETE /admin/usuarios/1" \
        "PATCH /admin/inventado" "GET /admin/usuarios/"; do
        pedir ${ruta_admin% *} "${ruta_admin#* }" "$token" '{}'
        [ "$STATUS $BODY" = "$RUTA_INEXISTENTE" ] || distintas="$distintas [$ruta_admin -> $STATUS]"
    done
    STATUS=$([ -z "$distintas" ] && echo 200 || echo 500); BODY="$distintas"
    verificar 200 "$quien: todo /admin responde igual que una ruta inexistente"
done
esperar 401 "un admin con el token vencido sí recibe 401"  GET /admin/metricas "$VENCIDO"
esperar 404 "ruta vieja: registrar profesional"           POST /profesionales/registrar "$ADMIN" '{}'
esperar 404 "ruta vieja: baja de paciente"                DELETE /pacientes/2 "$ADMIN" '{"motivo":"x"}'
esperar 404 "ruta vieja: baja de profesional"             DELETE /profesionales/6 "$ADMIN" '{"motivo":"x"}'
esperar 404 "ruta vieja: listado global de reservas"      GET /reservas "$ADMIN"
pedir GET /openapi
[[ "$BODY" == *'/admin'* ]] && STATUS=500
BODY=""; verificar 200 "la documentación pública no menciona /admin"

echo "== Panel: consultas"
esperar 200 "métricas"                                    GET /admin/metricas "$ADMIN" "" '"por_rol"'
esperar 200 "usuarios de todos los roles"                 GET /admin/usuarios "$ADMIN" "" '"total":'
esperar 200 "filtro por rol"                              GET "/admin/usuarios?rol=Profesional" "$ADMIN" "" '"total":3'
esperar 200 "filtro por rol y estado"                     GET "/admin/usuarios?rol=Profesional&activo=0" "$ADMIN" "" '"total":1'
esperar 400 "filtro inválido"                             GET "/admin/usuarios?rol=Root" "$ADMIN"
esperar 400 "filtro no permitido"                         GET "/admin/usuarios?password=x" "$ADMIN"
pedir GET /admin/usuarios "$ADMIN"
[[ "$BODY" == *'"password"'* || "$BODY" == *'$2y$'* ]] && STATUS=500
BODY=""; verificar 200 "el listado no expone contraseñas ni hashes"
esperar 200 "ficha de una cuenta"                         GET /admin/usuarios/1 "$ADMIN" "" '"rol":"Paciente"'
esperar 404 "ficha inexistente"                           GET /admin/usuarios/9999 "$ADMIN"
esperar 400 "ID inválido"                                 GET /admin/usuarios/abc "$ADMIN"
esperar 200 "reservas de todos"                           GET /admin/reservas "$ADMIN" "" '"total":'

echo "== Panel: altas y contraseña temporal"
esperar 400 "profesional sin profesión"                   POST /admin/usuarios "$ADMIN" '{"rol":"Profesional","nombre":"Ana","apellido":"Sosa","email":"ana@test.local","telefono":"2914500300"}'
esperar 400 "rol inexistente"                             POST /admin/usuarios "$ADMIN" '{"rol":"Root","nombre":"Ana","apellido":"Sosa","email":"ana@test.local","telefono":"2914500300"}'
esperar 400 "profesión en un paciente"                    POST /admin/usuarios "$ADMIN" '{"rol":"Paciente","profesion":"x","nombre":"Ana","apellido":"Sosa","email":"ana@test.local","telefono":"2914500300"}'
esperar 201 "crear un profesional"                        POST /admin/usuarios "$ADMIN" '{"rol":"Profesional","profesion":"Cardióloga","nombre":"Ana","apellido":"Sosa","email":"ana@test.local","telefono":"2914500300"}' '"password_temporal"'
ID_NUEVO=$(echo "$BODY" | sed -E 's/.*"usuario":\{"id":([0-9]+).*/\1/')
TEMPORAL=$(echo "$BODY" | sed -E 's/.*"password_temporal":"([^"]+)".*/\1/')
esperar 409 "email repetido"                              POST /admin/usuarios "$ADMIN" '{"rol":"Paciente","nombre":"Eva","apellido":"Sosa","email":"ana@test.local","telefono":"2914500301"}' '"errors":{"email"'
pedir POST /auth/login "" "{\"email\":\"ana@test.local\",\"password\":\"$TEMPORAL\"}"
verificar 200 "ingresa con la temporal"
TOKEN_TEMPORAL=$(echo "$BODY" | sed -E 's/.*"token":"([^"]+)".*/\1/')
esperar 200 "/auth/me avisa que debe cambiarla"           GET /auth/me "$TOKEN_TEMPORAL" "" '"debe_cambiar_password":true'
esperar 403 "todo lo demás queda bloqueado"               GET /reservas/mis-reservas "$TOKEN_TEMPORAL" "" '"code":"PASSWORD_TEMPORAL"'
esperar 200 "en rutas públicas es un anónimo"             GET /profesionales "$TOKEN_TEMPORAL"
esperar 422 "cambio con la actual incorrecta (no 401)"    PATCH /auth/password "$TOKEN_TEMPORAL" '{"password_actual":"Equivocada1","password_nueva":"ClaveNueva1"}' '"errors":{"password_actual"'
esperar 422 "contraseña nueva débil"                      PATCH /auth/password "$TOKEN_TEMPORAL" "{\"password_actual\":\"$TEMPORAL\",\"password_nueva\":\"abcdefgh\"}" '"errors":{"password_nueva"'
esperar 422 "nueva igual a la actual"                     PATCH /auth/password "$TOKEN_TEMPORAL" "{\"password_actual\":\"$TEMPORAL\",\"password_nueva\":\"$TEMPORAL\"}" 'distinta'
esperar 400 "cambio sin la actual"                        PATCH /auth/password "$TOKEN_TEMPORAL" '{"password_nueva":"ClaveNueva1"}'
esperar 200 "cambia la contraseña y recibe un token nuevo" PATCH /auth/password "$TOKEN_TEMPORAL" "{\"password_actual\":\"$TEMPORAL\",\"password_nueva\":\"$PASSWORD_PRUEBA\"}" '"token"'
TOKEN_NUEVO=$(echo "$BODY" | sed -E 's/.*"token":"([^"]+)".*/\1/')
esperar 401 "el token anterior deja de servir"            GET /auth/me "$TOKEN_TEMPORAL"
esperar 200 "el nuevo tiene acceso"                       GET /reservas/mis-reservas "$TOKEN_NUEVO"
esperar 409 "el admin no restablece la suya desde el panel" POST /admin/usuarios/9/password-temporal "$ADMIN"
esperar 200 "restablecer la de otro"                      POST "/admin/usuarios/$ID_NUEVO/password-temporal" "$ADMIN" "" '"password_temporal"'
esperar 401 "…y sus sesiones se cierran"                  GET /auth/me "$TOKEN_NUEVO"

echo "== Panel: correos"
pedir GET /admin/configuracion/smtp "$ADMIN"
if [[ "$BODY" != *'"host":"127.0.0.1"'* || "$BODY" != *'"origen":"env"'* ]]; then
    echo "El correo NO apunta al receptor local: se aborta para no enviar nada real ($BODY)" >&2
    exit 2
fi
esperar 201 "enviar un correo"                            POST /admin/usuarios/1/correos "$ADMIN" '{"asunto":"Cambio de horario","mensaje":"Linea uno\n<script>alert(1)</script>"}' '"estado":"Enviado"'
BODY=$(correos_recibidos); STATUS=200
[[ "$BODY" == *"Subject: Cambio de horario"* && "$BODY" == *"paciente1@test.local"* && "$BODY" == *"&lt;script&gt;"* ]] || STATUS=500
verificar 200 "llegó al destinatario y el HTML va escapado"
esperar 400 "asunto con salto de línea"                   POST /admin/usuarios/1/correos "$ADMIN" '{"asunto":"a\r\nBcc: x@test.local","mensaje":"x"}'
esperar 400 "correo sin mensaje"                          POST /admin/usuarios/1/correos "$ADMIN" '{"asunto":"x"}'
esperar 404 "correo a una cuenta inexistente"             POST /admin/usuarios/9999/correos "$ADMIN" '{"asunto":"x","mensaje":"y"}'
pedir POST /admin/usuarios "$ADMIN" '{"rol":"Paciente","nombre":"Rita","apellido":"Lopez","email":"rechazado@test.local","telefono":"2914500302"}'
ID_RECHAZADO=$(echo "$BODY" | sed -E 's/.*"usuario":\{"id":([0-9]+).*/\1/')
esperar 502 "si el servidor lo rechaza se informa"        POST "/admin/usuarios/$ID_RECHAZADO/correos" "$ADMIN" '{"asunto":"x","mensaje":"y"}'
esperar 200 "…y queda como fallido"                       GET "/admin/correos?estado=Fallido" "$ADMIN" "" '"total":1'
esperar 200 "reintentar los pendientes"                   POST /admin/correos/pendientes "$ADMIN" "" '"enviados":0,"fallidos":1,"restantes":1'

echo "== Panel: bajas y reactivación"
esperar 409 "un admin no se da de baja a sí mismo"        POST /admin/usuarios/9/baja "$ADMIN" '{"motivo":"x"}'
esperar 400 "baja sin motivo"                             POST /admin/usuarios/1/baja "$ADMIN" '{}'
esperar 400 "cancelar_reservas que no es booleano"        POST /admin/usuarios/1/baja "$ADMIN" '{"motivo":"x","cancelar_reservas":"si"}'
esperar 404 "baja de una cuenta inexistente"              POST /admin/usuarios/9999/baja "$ADMIN" '{"motivo":"x"}'
esperar 409 "con reservas futuras advierte"               POST /admin/usuarios/1/baja "$ADMIN" '{"motivo":"Motivo interno reservado"}' '"code":"RESERVAS_FUTURAS"'
esperar 200 "…y no cambió nada"                           GET /admin/usuarios/1 "$ADMIN" "" '"activo":true'
esperar 200 "paciente1 todavía tiene su turno"            GET "/admin/reservas?idpaciente=1&estado=Confirmada&fecha_reserva=$DIA" "$ADMIN" "" '"total":1'
esperar 200 "confirmada: cancela y da de baja"            POST /admin/usuarios/1/baja "$ADMIN" '{"motivo":"Motivo interno reservado","cancelar_reservas":true}' '"activo":false'
esperar 200 "sus turnos quedaron cancelados"              GET "/admin/reservas?idpaciente=1&estado=Confirmada&fecha_reserva=$DIA" "$ADMIN" "" '"total":0'
esperar 200 "el horario vuelve a estar libre"             GET "/profesionales/6/disponibilidad?fecha=$DIA" "$PAC2" "" '{"hora":"11:00","disponible":true}'
esperar 401 "la cuenta ya no entra"                       GET /auth/me "$PAC" "" '"code":"USUARIO_INACTIVO"'
BODY=$(correos_recibidos); STATUS=200
[[ "$BODY" == *"dada de baja"* && "$BODY" == *"se cancelaron estos turnos"* && "$BODY" != *"Motivo interno reservado"* ]] || STATUS=500
verificar 200 "recibió el aviso con los turnos y sin el motivo"
esperar 409 "dar de baja dos veces"                       POST /admin/usuarios/1/baja "$ADMIN" '{"motivo":"x"}'
esperar 200 "reactivar"                                   POST /admin/usuarios/1/reactivar "$ADMIN" "" '"activo":true'
esperar 409 "reactivar una activa"                        POST /admin/usuarios/1/reactivar "$ADMIN"
esperar 200 "baja de un profesional con turnos"           POST /admin/usuarios/6/baja "$ADMIN" '{"motivo":"x","cancelar_reservas":true}' '"activo":false'
esperar 200 "cada paciente afectado recibe su aviso"      GET "/admin/correos?tipo=turno_cancelado&estado=Enviado" "$ADMIN" "" '"usuario_id":2'
esperar 404 "no se le puede reservar"                     POST /reservas "$PAC2" "{\"idProfesional\":6,\"fecha_reserva\":\"$DIA 14:00:00\"}"

pedir POST /admin/usuarios "$ADMIN" '{"rol":"Admin","nombre":"Segundo","apellido":"Admin","email":"admin2@test.local","telefono":"2914500303"}'
ID_ADMIN2=$(echo "$BODY" | sed -E 's/.*"usuario":\{"id":([0-9]+).*/\1/')
TEMP2=$(echo "$BODY" | sed -E 's/.*"password_temporal":"([^"]+)".*/\1/')
pedir POST /auth/login "" "{\"email\":\"admin2@test.local\",\"password\":\"$TEMP2\"}"
TOKEN2=$(echo "$BODY" | sed -E 's/.*"token":"([^"]+)".*/\1/')
esperar 403 "admin con contraseña temporal no usa el panel" GET /admin/metricas "$TOKEN2" "" '"code":"PASSWORD_TEMPORAL"'
pedir PATCH /auth/password "$TOKEN2" "{\"password_actual\":\"$TEMP2\",\"password_nueva\":\"$PASSWORD_PRUEBA\"}"
TOKEN2=$(echo "$BODY" | sed -E 's/.*"token":"([^"]+)".*/\1/')
curl -s -o /dev/null -X POST "$BASE/admin/usuarios/$ID_ADMIN2/baja" -H "Authorization: Bearer $ADMIN" -H 'Content-Type: application/json' -d '{"motivo":"carrera"}' &
curl -s -o /dev/null -X POST "$BASE/admin/usuarios/9/baja" -H "Authorization: Bearer $TOKEN2" -H 'Content-Type: application/json' -d '{"motivo":"carrera"}' &
wait
BODY=$(mysql_stack -N -e "SELECT COUNT(*) FROM sistemareservas.usuario WHERE rol = 'Admin' AND activo = 1" | tr -d '[:space:]')
STATUS=$([ "$BODY" = "1" ] && echo 200 || echo 500)
verificar 200 "dos admins dándose de baja a la vez dejan uno activo"
mysql_stack -e "UPDATE sistemareservas.usuario SET activo = 1 WHERE id = 9"

echo "== Panel: configuración"
esperar 200 "contacto inicial: el del .env"               GET /admin/configuracion/contacto "$ADMIN" "" '"origen":"env"'
esperar 400 "contacto con formato inválido"               PUT /admin/configuracion/contacto "$ADMIN" '{"email":"no-es-email","telefono":"abc"}'
esperar 200 "guardar contacto"                            PUT /admin/configuracion/contacto "$ADMIN" '{"email":"ayuda@test.local","telefono":"+54 291 111-2222","horario":""}' '"origen":"panel"'
esperar 401 "el login de una inactiva usa el nuevo"       POST /auth/login "" "{\"email\":\"inactivo@test.local\",\"password\":\"$PASSWORD_PRUEBA\"}" '"contacto":{"email":"ayuda@test.local","telefono":"+54 291 111-2222"}'
SMTP_OK='"from":"avisos@test.local","from_name":"Clinica","password_actual":"'$PASSWORD_PRUEBA'"'
esperar 422 "SMTP con la contraseña del admin incorrecta" PUT /admin/configuracion/smtp "$ADMIN" '{"host":"smtp.test.invalid","port":465,"from":"avisos@test.local","from_name":"Clinica","password_actual":"Equivocada1","usuario":"u","password":"p"}' '"errors":{"password_actual"'
esperar 422 "cambiar de servidor exige la clave SMTP"     PUT /admin/configuracion/smtp "$ADMIN" "{\"host\":\"smtp.test.invalid\",\"port\":465,$SMTP_OK}" '"errors":{"password"'
esperar 400 "puerto no permitido"                         PUT /admin/configuracion/smtp "$ADMIN" "{\"host\":\"smtp.test.invalid\",\"port\":25,$SMTP_OK}"
esperar 400 "nombre de remitente con salto de línea"      PUT /admin/configuracion/smtp "$ADMIN" "{\"host\":\"smtp.test.invalid\",\"port\":465,\"from\":\"a@test.local\",\"from_name\":\"a\\nb\",\"password_actual\":\"$PASSWORD_PRUEBA\"}"
esperar 422 "si no conecta no se guarda"                  PUT /admin/configuracion/smtp "$ADMIN" "{\"host\":\"smtp.test.invalid\",\"port\":465,\"usuario\":\"usuario-secreto\",\"password\":\"ClaveSmtpSecreta9\",$SMTP_OK}" 'No se pudo conectar'
esperar 200 "…sigue la configuración anterior"            GET /admin/configuracion/smtp "$ADMIN" "" '"host":"127.0.0.1"'

echo "== Auditoría"
esperar 200 "bajas registradas con su actor"              GET "/admin/auditoria?operacion=usuario.baja" "$ADMIN" "" '"actor":{"id":9'
esperar 200 "login fallido registrado"                    GET "/admin/auditoria?operacion=sesion.fallida" "$ADMIN" "" '"resultado":"fallo"'
esperar 200 "consulta de ficha de paciente registrada"    GET "/admin/auditoria?operacion=paciente.consulta" "$ADMIN" "" '"operacion":"paciente.consulta"'
esperar 200 "la auditoría dice sobre quién, con nombre"    GET "/admin/auditoria?operacion=usuario.baja&entidad_id=1" "$ADMIN" "" '"personas":[{"id":1,"nombre":"Lucía Belén Fernández","rol":"Paciente"}]'
esperar 200 "descarga de adjunto registrada"              GET "/admin/auditoria?operacion=adjunto.descarga" "$ADMIN" "" '"actor":{"id":6'
esperar 200 "historial de un usuario (como actor o afectado)" GET "/admin/auditoria?usuario=1&operacion=usuario.baja" "$ADMIN" "" '"total":1'
esperar 200 "rango de fechas"                             GET "/admin/auditoria?desde=2000-01-01&hasta=2000-01-02" "$ADMIN" "" '"total":0'
esperar 400 "operación inexistente"                       GET "/admin/auditoria?operacion=x" "$ADMIN"
esperar 400 "fecha inválida"                              GET "/admin/auditoria?desde=ayer" "$ADMIN"
BODY=$(mysql_stack -N -e "SELECT COUNT(*) FROM sistemareservas.auditoria WHERE detalle LIKE '%$PASSWORD_PRUEBA%' OR detalle LIKE '%$TEMPORAL%' OR detalle LIKE '%ClaveSmtpSecreta9%' OR detalle LIKE '%usuario-secreto%' OR detalle LIKE '%Paciente estable%'" | tr -d '[:space:]')
STATUS=$([ "$BODY" = "0" ] && echo 200 || echo 500)
verificar 200 "la auditoría no guarda contraseñas, credenciales ni contenido clínico"
STATUS=200; BODY=""
mysql_stack -e "UPDATE sistemareservas.auditoria SET actor_nombre = 'otro'" && STATUS=500
verificar 200 "la auditoría rechaza UPDATE"
STATUS=200
mysql_stack -e "DELETE FROM sistemareservas.auditoria" && STATUS=500
verificar 200 "la auditoría rechaza DELETE"
BODY=$(docker compose logs app 2>/dev/null); STATUS=200
[[ "$BODY" == *"ClaveSmtpSecreta9"* || "$BODY" == *"$TEMPORAL"* || "$BODY" == *"$PASSWORD_PRUEBA"* ]] && STATUS=500
BODY=""; verificar 200 "los logs no contienen contraseñas"

echo
if [ "$FALLOS" -gt 0 ]; then
    echo "RESULTADO: $FALLOS de $TOTAL verificaciones fallaron"
    exit 1
fi
echo "RESULTADO: $TOTAL verificaciones OK"
