BEGIN;
SELECT plan(8);
-- Reproduce managed-service endpoint defaults and blanket execution grants.
ALTER DEFAULT PRIVILEGES GRANT EXECUTE ON FUNCTIONS TO bd_web,bd_oidc,bd_provider,bd_worker,bd_provision;
GRANT EXECUTE ON ALL FUNCTIONS IN SCHEMA braindump TO bd_web,bd_oidc,bd_provider,bd_worker,bd_provision;
SELECT ok(has_function_privilege('bd_web','braindump.issue_session(uuid,text)','EXECUTE'),'fixture reproduces private issuance bypass');
SELECT braindump.configure_runtime_grants();
SELECT ok(NOT has_function_privilege('bd_web','braindump.issue_session(uuid,text)','EXECUTE'),'web cannot issue unverified sessions');
SELECT ok(NOT has_function_privilege('bd_worker','braindump.resolve_session(text)','EXECUTE'),'worker cannot use web API');
SELECT ok(NOT has_function_privilege('bd_web','braindump.finish_ai_turn(uuid,text,text)','EXECUTE'),'web cannot use provider capability');
SELECT ok(has_function_privilege('bd_web','braindump.authenticate_password(text,text)','EXECUTE'),'password authentication remains available');
SELECT ok(has_function_privilege('bd_provider','braindump.finish_ai_turn(uuid,text,text)','EXECUTE'),'provider completion remains available');
CREATE FUNCTION braindump.test_future_private() RETURNS boolean LANGUAGE plpgsql AS $$ BEGIN RETURN true; END; $$;
SELECT ok(NOT has_function_privilege('bd_web','braindump.test_future_private()','EXECUTE'),'future private functions do not inherit endpoint execution');
SELECT ok(NOT has_function_privilege('bd_oidc','braindump.test_future_private()','EXECUTE'),'future private functions do not inherit PUBLIC execution');
SELECT * FROM finish();
ROLLBACK;
