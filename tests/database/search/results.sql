BEGIN;
SELECT plan(9);
INSERT INTO public."user"(id,email,roles,display_name,created_at) VALUES
('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa','search-owner@example.test','[]','Owner',now()),
('bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb','search-other@example.test','[]','Other',now());
CREATE TEMP TABLE search_token AS SELECT auth_token FROM braindump.issue_session('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa','password');
INSERT INTO public.recording(id,owner_id,title,audio_file_path,mime_type,file_size_bytes,status,transcription,created_at,updated_at) VALUES
('11111111-aaaa-4aaa-8aaa-aaaaaaaaaaaa','aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa','Notes','search-one.webm','audio/webm',40000,'completed','PostgreSQL database development',now(),now()),
('22222222-aaaa-4aaa-8aaa-aaaaaaaaaaaa','aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa','PostgreSQL architecture','search-two.webm','audio/webm',40000,'completed','Development of database applications',now(),now()),
('33333333-aaaa-4aaa-8aaa-aaaaaaaaaaaa','bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb','PostgreSQL','search-foreign.webm','audio/webm',40000,'completed','PostgreSQL database development',now(),now());
SELECT results_eq($$SELECT id FROM braindump.list_recordings((SELECT auth_token FROM search_token),'postgresql',1000,0)$$,
 $$VALUES ('22222222-aaaa-4aaa-8aaa-aaaaaaaaaaaa'::uuid),('11111111-aaaa-4aaa-8aaa-aaaaaaaaaaaa'::uuid)$$,'title weight ranks above body; foreign recordings excluded');
SELECT is((SELECT total FROM braindump.list_recordings((SELECT auth_token FROM search_token),'postgresql',1,0)),2::bigint,'limited page retains total matches');
SELECT is((SELECT id FROM braindump.list_recordings((SELECT auth_token FROM search_token),'postgresql',1,1)),'11111111-aaaa-4aaa-8aaa-aaaaaaaaaaaa'::uuid,'ranked pagination preserves the second match');
SELECT is((SELECT count(*) FROM braindump.list_recordings((SELECT auth_token FROM search_token),'"database development"',1000,0)),1::bigint,'quoted phrases use web-search semantics');
SELECT is((SELECT id FROM braindump.list_recordings((SELECT auth_token FROM search_token),'postgresql -architecture',1000,0)),'11111111-aaaa-4aaa-8aaa-aaaaaaaaaaaa'::uuid,'negation is preserved');
SELECT is((SELECT count(*) FROM braindump.list_recordings((SELECT auth_token FROM search_token),'architecture OR nonexistent',1000,0)),1::bigint,'OR syntax is preserved');
SELECT is((SELECT count(*) FROM braindump.list_recordings((SELECT auth_token FROM search_token),'',1000,0)),2::bigint,'empty search uses ordinary owner-only listing');
SELECT is((SELECT count(*) FROM braindump.list_recordings((SELECT auth_token FROM search_token),'nonexistent',1000,0)),0::bigint,'no matching terms returns an empty result');
UPDATE public.recording SET transcription=NULL WHERE id='11111111-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
SELECT is((SELECT count(*) FROM braindump.list_recordings((SELECT auth_token FROM search_token),'postgresql',1000,0)),1::bigint,'trigger removes obsolete search terms');
SELECT * FROM finish();
ROLLBACK;
