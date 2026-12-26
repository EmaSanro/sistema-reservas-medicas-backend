#!/usr/bin/env bash
# Suite end-to-end de la API contra el stack de docker compose.
#
#   E2E_RESET_DB=1 bash tests/e2e/run.sh
#
# ATENCION: recrea la base de datos del stack (DROP + CREATE + fixtures).
# Por eso exige E2E_RESET_DB=1: no la corras contra una base con datos reales.
set -u

BASE="${BASE:-http://localhost:8080/api}"
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
E2E="$ROOT/tests/e2e"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

# Credencial solo de prueba: existe unicamente en los fixtures de esta suite.
PASSWORD_PRUEBA="Prueba1234"

if [ "${E2E_RESET_DB:-0}" != "1" ]; then
    echo "Esta suite BORRA y recrea la base del stack. Corré: E2E_RESET_DB=1 bash tests/e2e/run.sh" >&2
    exit 2
fi

cd "$ROOT" || exit 2
export MSYS_NO_PATHCONV=1 # Git Bash: que no reescriba las rutas que van al contenedor
ruta() { if command -v cygpath >/dev/null 2>&1; then cygpath -m "$1"; else echo "$1"; fi; }
mysql_stack() { docker compose exec -T db mysql -uroot -proot --default-character-set=utf8mb4 "$@" 2>/dev/null; }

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
esperar 400 "baja con motivo como array"                  DELETE /pacientes/2 "$ADMIN" '{"motivo":["x"]}'
esperar 409 "baja de paciente con reservas futuras"       DELETE /pacientes/1 "$ADMIN" '{"motivo":"Prueba"}'

echo "== Profesionales"
esperar 200 "listado público solo muestra activos"        GET /profesionales "" "" '"total":2'
esperar 200 "el admin ve también los dados de baja"       GET /profesionales "$ADMIN" "" '"total":3'
esperar 403 "un profesional no edita a otro (IDOR)"       PATCH /profesionales/7 "$PROF" '{"profesion":"Hacker"}'
esperar 403 "…ni averigua qué ids existen"                PATCH /profesionales/999 "$PROF" '{"profesion":"Hacker"}'
esperar 200 "un profesional edita su perfil"              PATCH /profesionales/6 "$PROF" '{"nombre":"Juan Carlos"}'
esperar 403 "solo el admin registra profesionales"        POST /profesionales/registrar "$PROF" '{}'
esperar 400 "registro con profesión como array"           POST /profesionales/registrar "$ADMIN" '{"nombre":"A","apellido":"B","email":"p@test.local","telefono":"2914500200","profesion":["x"],"password":"Abcdef12"}'
esperar 409 "baja de profesional con reservas futuras"    DELETE /profesionales/6 "$ADMIN" '{"motivo":"Prueba"}'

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
esperar 403 "un profesional no ve el listado global"      GET /reservas "$PROF"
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

echo
if [ "$FALLOS" -gt 0 ]; then
    echo "RESULTADO: $FALLOS de $TOTAL verificaciones fallaron"
    exit 1
fi
echo "RESULTADO: $TOTAL verificaciones OK"
