BEGIN;
SELECT plan(3);
INSERT INTO public."user" (id, email, roles, display_name, created_at)
VALUES ('11111111-1111-4111-8111-111111111111', 'sql-trigger@example.com', '[]', 'SQL test', now());
INSERT INTO public.recording (id, owner_id, title, audio_file_path, mime_type, file_size_bytes, status, transcription, created_at, updated_at)
VALUES ('22222222-2222-4222-8222-222222222222', '11111111-1111-4111-8111-111111111111', 'Architecture', 'trigger-test.webm', 'audio/webm', 1, 'completed', 'PostgreSQL', now(), now());
SELECT ok(search_vector @@ plainto_tsquery('english', 'architecture'), 'insert indexes title') FROM public.recording WHERE id = '22222222-2222-4222-8222-222222222222';
SELECT ok(search_vector @@ plainto_tsquery('english', 'postgresql'), 'insert indexes transcript') FROM public.recording WHERE id = '22222222-2222-4222-8222-222222222222';
UPDATE public.recording SET title = 'Recovery', transcription = NULL WHERE id = '22222222-2222-4222-8222-222222222222';
SELECT ok(search_vector @@ plainto_tsquery('english', 'recovery') AND NOT search_vector @@ plainto_tsquery('english', 'postgresql'), 'update removes stale terms') FROM public.recording WHERE id = '22222222-2222-4222-8222-222222222222';
SELECT * FROM finish();
ROLLBACK;
