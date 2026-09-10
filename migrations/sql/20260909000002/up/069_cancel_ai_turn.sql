-- User command: validates the login and current ownership inside its transaction.
CREATE OR REPLACE FUNCTION braindump.cancel_ai_turn(p_token text, p_id uuid)
RETURNS boolean LANGUAGE plpgsql VOLATILE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_session uuid;
BEGIN
    SELECT t.session_id INTO v_session FROM braindump.ai_turn t WHERE t.id=p_id;
    PERFORM braindump.require_chat(p_token,v_session);
    PERFORM t.id FROM braindump.ai_turn t WHERE t.id=p_id AND t.state='running' FOR UPDATE;
    IF NOT FOUND THEN RETURN false; END IF;
    PERFORM braindump.end_ai_turn(p_id,'cancelled');
    RETURN true;
END;
$$;
REVOKE ALL ON FUNCTION braindump.cancel_ai_turn(text,uuid) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.cancel_ai_turn(text,uuid) TO bd_web;
