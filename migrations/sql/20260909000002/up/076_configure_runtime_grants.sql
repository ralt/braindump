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
END;
$$;
REVOKE ALL ON FUNCTION braindump.configure_runtime_grants() FROM PUBLIC;
