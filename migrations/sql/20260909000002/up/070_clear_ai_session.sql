-- User command: validates the login and current ownership inside its transaction.
CREATE OR REPLACE FUNCTION braindump.clear_ai_session(p_token text, p_id uuid)
RETURNS void LANGUAGE plpgsql VOLATILE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    PERFORM braindump.require_chat(p_token,p_id);
    DELETE FROM public.ai_session WHERE id=p_id;
END;
$$;
REVOKE ALL ON FUNCTION braindump.clear_ai_session(text,uuid) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.clear_ai_session(text,uuid) TO bd_web;
