# Imagen del backend (L3). La misma imagen sirve para backend-1 y backend-2:
# cada contenedor recibe su PORT, INSTANCE_NAME y DB_SYNC por variables de entorno.
FROM node:24-alpine AS build
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY . .
RUN npm run build && npm prune --omit=dev

FROM node:24-alpine
ENV NODE_ENV=production NO_COLOR=1
WORKDIR /app
COPY --from=build /app/package.json ./
COPY --from=build /app/node_modules ./node_modules
COPY --from=build /app/dist ./dist
RUN mkdir -p uploads && chown node:node uploads
USER node
CMD ["node", "dist/main"]
