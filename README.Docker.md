### Building and running your application

When you're ready, start your application by running:
`docker compose up --build`.

Your application will be available at http://localhost:9000.

### PHP extensions
If your application requires specific PHP extensions to run, they will need to be added to the Dockerfile. Follow the instructions and example in the Dockerfile to add them.

### Deploying your application to the cloud

First, build your image, e.g.: `docker build -t myapp .`.
If your cloud uses a different CPU architecture than your development
machine (e.g., you are on a Mac M1 and your cloud provider is amd64),
you'll want to build the image for that platform, e.g.:
`docker build --platform=linux/amd64 -t myapp .`.

Then, push it to your registry, e.g. `docker push myregistry.com/myapp`.

Consult Docker's [getting started](https://docs.docker.com/go/get-started-sharing/)
docs for more detail on building and pushing.
### Configuración

Copiá `.env.example` a `.env` y completá los valores. Las variables nuevas
(`APP_TIMEZONE`, `CORS_ALLOWED_ORIGINS`, `MAIL_FROM`) tienen un valor por
defecto razonable para desarrollo.

`SOPORTE_EMAIL`, `SOPORTE_TELEFONO` y `SOPORTE_HORARIO` son el contacto de la
clínica que recibe un usuario con la cuenta dada de baja (401 con
`code: USUARIO_INACTIVO`) para pedir la reactivación. Son opcionales; un valor
con formato inválido se descarta y queda registrado en el log.

Si cambia `docker/php.ini` o el `Dockerfile` hay que reconstruir la imagen:
`docker compose up -d --build`.

### Tests

```bash
# Unitarios (reglas de validación, ciclo de vida de la reserva, etc.)
docker compose exec app composer test

# End-to-end contra el stack levantado. BORRA y recrea la base de datos.
E2E_RESET_DB=1 bash tests/e2e/run.sh
```
