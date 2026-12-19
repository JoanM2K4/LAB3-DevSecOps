# Imagen del servicio de consulta de catalogo (COVE, datos ficticios).
# Base fijada por digest (Paso 8): el tag puede moverse, el sha256 no.
FROM php:8.3-cli-bookworm@sha256:ab657f49471efd8ec265ce14ee20a855e19aee3f3ed3c55910528dab9fa3ffd8

# Sin bytecode en cache y sin bufferizar la salida: los logs deben salir a stdout.
ENV PHP_OPCACHE_ENABLE=0 \
    PHP_OUTPUT_BUFFERING=0

RUN { \
        echo 'opcache.enable=0'; \
        echo 'opcache.enable_cli=0'; \
        echo 'output_buffering=0'; \
        echo 'expose_php=0'; \
    } > /usr/local/etc/php/conf.d/zz-servicio.ini

WORKDIR /app

# La base bookworm arrastra CVEs HIGH/CRITICAL CON PARCHE disponible
# (libpam 1.5.2-6+deb12u2, zlib 1.2.13, libzstd 1.5.4, linux-libc-dev 6.1.192-2).
# Trivy bloquea el pipeline por ellas, asi que se actualizan en la construccion.
# Corre como root a proposito: tiene que ir antes de la instruccion USER.
RUN apt-get update \
    && apt-get upgrade -y --no-install-recommends \
    && rm -rf /var/lib/apt/lists/*

# Codigo del servicio y base SQLite ficticia (solo lectura en runtime).
COPY app/ /app/app/
COPY seed/sistema.db /data/sistema.db

# Usuario numerico sin home: sin privilegios dentro del contenedor.
RUN useradd --uid 10001 --no-create-home appuser \
    && chown -R 10001 /data

USER 10001

EXPOSE 8000

# La imagen oficial no trae curl: se consulta /health con el propio PHP.
HEALTHCHECK --interval=30s --timeout=3s --start-period=5s --retries=3 \
    CMD php -r 'exit(@file_get_contents("http://127.0.0.1:8000/health") ? 0 : 1);'

CMD ["php", "-S", "0.0.0.0:8000", "-t", "/app", "/app/app/main.php"]
