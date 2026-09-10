-- Provider-only capability. Login expiry/logout do not discard accepted work. Turn lock arbitrates completion/cancel/abandon; identical completion retries succeed.
CREATE OR REPLACE FUNCTION braindump.finish_ai_turn(p_id uuid, p_token text, p_content text)
RETURNS boolean LANGUAGE plpgsql VOLATILE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_turn braindump.ai_turn%ROWTYPE;
BEGIN
    SELECT * INTO v_turn FROM braindump.ai_turn t WHERE t.id=p_id FOR UPDATE;
    IF NOT FOUND OR v_turn.completion_digest IS DISTINCT FROM public.digest(p_token,'sha256') THEN RETURN false; END IF;
    IF p_content IS NULL THEN RAISE EXCEPTION 'invalid_completion' USING ERRCODE='22023'; END IF;
    IF v_turn.state='completed' THEN
        IF v_turn.result_digest=public.digest(p_content,'sha256') THEN RETURN true; END IF;
        RAISE EXCEPTION 'completion_conflict' USING ERRCODE='23505';
    END IF;
    IF v_turn.state<>'running' OR v_turn.deadline<=clock_timestamp() THEN RETURN false; END IF;
    UPDATE braindump.ai_turn SET state='completed',result_digest=public.digest(p_content,'sha256'),
      assistant_message_id=CASE WHEN p_content='' THEN NULL ELSE assistant_message_id END WHERE id=p_id;
    IF p_content='' THEN DELETE FROM public.ai_message WHERE id=v_turn.assistant_message_id;
    ELSE UPDATE public.ai_message SET content=p_content WHERE id=v_turn.assistant_message_id; END IF;
    RETURN true;
END;
$$;
REVOKE ALL ON FUNCTION braindump.finish_ai_turn(uuid,text,text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.finish_ai_turn(uuid,text,text) TO bd_provider;
