# Práctica 4.3 – L2: cliente. Simula el frontend o el navegador del usuario.
# Solo lleva curl y nc para comprobar qué puede alcanzar desde la red pública.
FROM alpine:3.20
RUN apk add --no-cache curl netcat-openbsd
USER nobody
CMD ["tail", "-f", "/dev/null"]
