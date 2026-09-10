BEGIN;
SELECT plan(5);
SELECT braindump.provision_user('77777777-7777-4777-8777-777777777777','quota-window@example.test','window-password','Quota Window');
INSERT INTO braindump.recording_usage VALUES
('88888888-8888-4888-8888-888888888888','77777777-7777-4777-8777-777777777777','2026-09-08 12:00:00+00',60,decode('00','hex'));
SELECT is(braindump.quota_remaining_at('77777777-7777-4777-8777-777777777777','2026-09-09 12:00:00+00'),86340::bigint,'lower quota boundary is inclusive');
SELECT is(braindump.quota_remaining_at('77777777-7777-4777-8777-777777777777','2026-09-09 12:00:00.000001+00'),86400::bigint,'charge ages out after the boundary');
SELECT is(braindump.quota_remaining_at('99999999-9999-4999-8999-999999999999','2026-09-09 12:00:00+00'),86400::bigint,'quota does not include another account');
SELECT ok(NOT has_function_privilege('bd_web','braindump.quota_remaining_at(uuid,timestamptz)','EXECUTE'),'runtime cannot select actor or quota evaluation time');
SELECT ok(NOT has_function_privilege('bd_web','braindump.read_actor(text)','EXECUTE'),'read authorization helper is private');
SELECT * FROM finish();
ROLLBACK;
