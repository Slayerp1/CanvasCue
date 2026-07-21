import { z } from 'zod';
import * as dotenv from 'dotenv';

dotenv.config();

const envSchema = z.object({
  RENDERER_API_TOKEN: z.string().min(1),
  LARAVEL_API_URL: z.string().url().default('http://localhost:8000/api/internal/renderer'),
  POLL_INTERVAL_MS: z.coerce.number().default(5000),
});

const parsed = envSchema.safeParse(process.env);

if (!parsed.success) {
  console.error('❌ Invalid environment variables:', parsed.error.format());
  process.exit(1);
}

export const config = parsed.data;
