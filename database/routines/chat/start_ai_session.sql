-- User command: validates the login and current ownership inside its transaction.
CREATE OR REPLACE FUNCTION braindump.start_ai_session(p_token text, p_recording uuid, p_skills jsonb, p_id uuid)
RETURNS TABLE(id uuid,created boolean) LANGUAGE plpgsql VOLATILE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_actor uuid := braindump.require_recording(p_token,p_recording); v_session uuid;
BEGIN
    IF NOT EXISTS(SELECT 1 FROM public.recording r WHERE r.id=p_recording AND r.status='completed') THEN
        RAISE EXCEPTION 'recording_not_completed' USING ERRCODE='55000';
    END IF;
    IF NOT EXISTS(SELECT 1 FROM public."user" u WHERE u.id=v_actor AND u.encrypted_ai_api_key IS NOT NULL) THEN
        RAISE EXCEPTION 'ai_key_required' USING ERRCODE='22023';
    END IF;
    SELECT s.id INTO v_session FROM public.ai_session s WHERE s.recording_id=p_recording;
    IF v_session IS NOT NULL THEN RETURN QUERY SELECT v_session,false; RETURN; END IF;
    INSERT INTO public.ai_session(id,recording_id,created_at) VALUES(p_id,p_recording,clock_timestamp() AT TIME ZONE 'UTC');
    PERFORM braindump.set_session_skills(p_token,p_id,p_skills);
    RETURN QUERY SELECT p_id,true;
END;
$$;
REVOKE ALL ON FUNCTION braindump.start_ai_session(text,uuid,jsonb,uuid) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.start_ai_session(text,uuid,jsonb,uuid) TO bd_web;
