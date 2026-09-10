-- Migration/deploy owner only. Reconcile endpoint ACLs after platform service provisioning.
CREATE OR REPLACE FUNCTION braindump.configure_runtime_grants()
RETURNS void LANGUAGE plpgsql VOLATILE SECURITY INVOKER SET search_path=pg_catalog,pg_temp
AS $$
BEGIN
REVOKE ALL ON ALL TABLES IN SCHEMA public FROM bd_web,bd_oidc,bd_provider,bd_worker,bd_provision;
REVOKE ALL ON ALL TABLES IN SCHEMA braindump FROM bd_web,bd_oidc,bd_provider,bd_worker,bd_provision;
REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM bd_web,bd_oidc,bd_provider,bd_worker,bd_provision;
GRANT SELECT,INSERT,UPDATE,DELETE ON public.messenger_messages TO bd_worker;
GRANT USAGE,SELECT ON SEQUENCE public.messenger_messages_id_seq TO bd_worker;
REVOKE CREATE ON SCHEMA public FROM PUBLIC;
-- Managed endpoints add EXECUTE to the migration owner's default ACLs, even for ro.
-- Clear both current grants and future defaults before restoring the explicit API surface.
ALTER DEFAULT PRIVILEGES REVOKE EXECUTE ON FUNCTIONS FROM PUBLIC,bd_web,bd_oidc,bd_provider,bd_worker,bd_provision;
ALTER DEFAULT PRIVILEGES REVOKE ALL ON TABLES FROM bd_web,bd_oidc,bd_provider,bd_worker,bd_provision;
ALTER DEFAULT PRIVILEGES REVOKE ALL ON SEQUENCES FROM bd_web,bd_oidc,bd_provider,bd_worker,bd_provision;
REVOKE ALL ON ALL FUNCTIONS IN SCHEMA braindump FROM PUBLIC,bd_web,bd_oidc,bd_provider,bd_worker,bd_provision;
GRANT EXECUTE ON FUNCTION braindump.authenticate_oidc(text,text,text,text) TO bd_oidc;
GRANT EXECUTE ON FUNCTION braindump.authenticate_password(text,text) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.list_sessions(text) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.resolve_session(text) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.revoke_all_sessions(text) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.revoke_session(text) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.rotate_session(text) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.begin_ai_turn(text,uuid,uuid,text) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.cancel_ai_turn(text,uuid) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.clear_ai_session(text,uuid) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.fail_ai_turn(uuid,text) TO bd_provider;
GRANT EXECUTE ON FUNCTION braindump.finish_ai_turn(uuid,text,text) TO bd_provider;
GRANT EXECUTE ON FUNCTION braindump.get_ai_session(text,uuid) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.get_recording_chat(text,uuid) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.set_session_skills(text,uuid,jsonb) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.start_ai_session(text,uuid,jsonb,uuid) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.admin_delete_recording(text,uuid) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.admin_list_recordings(text) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.admin_update_recording(text,uuid,text,text) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.claim_recording(uuid) TO bd_worker;
GRANT EXECUTE ON FUNCTION braindump.complete_recording(uuid,uuid,text,text) TO bd_worker;
GRANT EXECUTE ON FUNCTION braindump.create_recording(text,uuid,text,text,text,bigint,integer,text) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.delete_recording(text,uuid) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.fail_recording(uuid,uuid,text) TO bd_worker;
GRANT EXECUTE ON FUNCTION braindump.get_recording(text,uuid) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.list_recordings(text,text,integer,integer) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.recording_quota_remaining(text) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.retry_recording(text,uuid) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.worker_get_recording(uuid) TO bd_worker;
GRANT EXECUTE ON FUNCTION braindump.create_skill(text,uuid,text,text) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.delete_skill(text,uuid) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.get_skill(text,uuid) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.list_skills(text) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.update_skill(text,uuid,text,text) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.admin_create_user(text,uuid,text,text,text,boolean) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.admin_link_oidc(text,uuid,text,text) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.admin_list_users(text) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.admin_reset_password(text,uuid,text) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.admin_update_user(text,uuid,text,text,boolean,boolean) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.change_password(text,text,text) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.get_ai_credentials(text) TO bd_provider;
GRANT EXECUTE ON FUNCTION braindump.provision_user(uuid,text,text,text,boolean) TO bd_provision;
GRANT EXECUTE ON FUNCTION braindump.reset_user_password(uuid,text) TO bd_provision;
GRANT EXECUTE ON FUNCTION braindump.set_ai_credentials(text,text,text) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.update_user_profile(text,text) TO bd_web;
GRANT EXECUTE ON FUNCTION braindump.abandon_ai_turns() TO bd_worker;
GRANT EXECUTE ON FUNCTION braindump.audio_is_referenced(text) TO bd_worker;
GRANT EXECUTE ON FUNCTION braindump.claim_external_work() TO bd_worker;
GRANT EXECUTE ON FUNCTION braindump.configure_search(boolean) TO bd_worker;
GRANT EXECUTE ON FUNCTION braindump.due_recordings() TO bd_worker;
GRANT EXECUTE ON FUNCTION braindump.finish_external_work(uuid,uuid,bigint,text) TO bd_worker;
GRANT EXECUTE ON FUNCTION braindump.purge_auth_sessions() TO bd_worker;
GRANT EXECUTE ON FUNCTION braindump.record_dispatched(uuid) TO bd_worker;
GRANT EXECUTE ON FUNCTION braindump.reindex_search() TO bd_worker;
END;
$$;
REVOKE ALL ON FUNCTION braindump.configure_runtime_grants() FROM PUBLIC;
