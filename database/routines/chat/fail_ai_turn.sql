-- Provider failure can end only its own active bounded turn; it cannot authorize new work.
CREATE OR REPLACE FUNCTION braindump.fail_ai_turn(p_id uuid, p_token text)
RETURNS boolean LANGUAGE plpgsql VOLATILE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_turn braindump.ai_turn%ROWTYPE;
BEGIN
    SELECT * INTO v_turn FROM braindump.ai_turn t WHERE t.id=p_id FOR UPDATE;
    IF NOT FOUND OR v_turn.state<>'running' OR v_turn.deadline<=clock_timestamp() OR v_turn.completion_digest IS DISTINCT FROM public.digest(p_token,'sha256') THEN RETURN false; END IF;
    PERFORM braindump.end_ai_turn(p_id,'failed');
    RETURN true;
END;
$$;
REVOKE ALL ON FUNCTION braindump.fail_ai_turn(uuid,text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.fail_ai_turn(uuid,text) TO bd_provider;
