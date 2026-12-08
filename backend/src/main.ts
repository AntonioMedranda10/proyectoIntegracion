import { randomUUID } from 'node:crypto';
import { mkdirSync } from 'node:fs';
import { resolve } from 'node:path';
import { Logger, ValidationPipe } from '@nestjs/common';
import { ConfigService } from '@nestjs/config';
import { NestFactory } from '@nestjs/core';
import type { NestExpressApplication } from '@nestjs/platform-express';
import { DocumentBuilder, SwaggerModule } from '@nestjs/swagger';
import type { NextFunction, Request, Response } from 'express';
import { AppModule } from './app.module.js';

async function bootstrap() {
  const app = await NestFactory.create<NestExpressApplication>(AppModule);
  const config = app.get(ConfigService);
  const port = Number(config.get('PORT', 3001));
  const instance = config.get<string>('INSTANCE_NAME', `backend-${port}`);

  app.setGlobalPrefix('api');
  app.enableCors();
  app.useGlobalPipes(
    new ValidationPipe({
      whitelist: true,
      forbidNonWhitelisted: true,
      transform: true,
    }),
  );

  // Cada respuesta indica qué instancia la atendió (útil para demostrar el balanceo)
  // y lleva el X-Request-ID que envía L1 (NGINX), o uno nuevo si falta o no es válido.
  // Una línea JSON por solicitud permite seguirla en el log del proxy y en el de la instancia.
  // No se registran cabeceras, cuerpos ni tokens.
  const httpLog = new Logger('HTTP');
  app.use((req: Request, res: Response, next: NextFunction) => {
    const received = req.header('x-request-id');
    const requestId =
      received && /^[A-Za-z0-9._-]{1,100}$/.test(received)
        ? received
        : randomUUID();
    const start = process.hrtime.bigint();
    res.setHeader('X-Backend-Instance', instance);
    res.setHeader('X-Request-ID', requestId);
    // El healthcheck interno de Docker (sin X-Request-ID) no se registra para no llenar el log.
    const isDockerProbe = !received && req.path === '/api/health';
    res.on('finish', () => {
      if (isDockerProbe) return;
      httpLog.log(
        JSON.stringify({
          requestId,
          instance,
          method: req.method,
          path: req.path,
          status: res.statusCode,
          ms: Math.round(Number(process.hrtime.bigint() - start) / 1e6),
        }),
      );
    });
    next();
  });

  // En modo local (sin L5) el propio backend sirve las imágenes en /files.
  if (config.get('FILES_MODE', 'local') === 'local') {
    const uploadsDir = resolve(config.get<string>('UPLOADS_DIR', 'uploads'));
    mkdirSync(uploadsDir, { recursive: true });
    app.useStaticAssets(uploadsDir, { prefix: '/files/' });
  }

  const swaggerConfig = new DocumentBuilder()
    .setTitle('E-commerce API (L3)')
    .setDescription('API REST del backend - arquitectura de 5 nodos')
    .setVersion('1.0')
    .addBearerAuth()
    .build();
  SwaggerModule.setup(
    'api/docs',
    app,
    SwaggerModule.createDocument(app, swaggerConfig),
  );

  await app.listen(port, '0.0.0.0');
  Logger.log(
    `${instance} escuchando en http://0.0.0.0:${port}/api`,
    'Bootstrap',
  );
}
await bootstrap();
