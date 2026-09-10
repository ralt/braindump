-- Protected read: authorization and data use one statement snapshot, without row locks.
CREATE OR REPLACE FUNCTION braindump.get_recording_chat(p_token text, p_recording uuid)
RETURNS TABLE(id uuid,recording_id uuid,title text,created_at timestamp,messages jsonb,skills jsonb) LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_session uuid;
BEGIN
    PERFORM braindump.read_recording_owner(p_token,p_recording);
    SELECT s.id INTO v_session FROM public.ai_session s WHERE s.recording_id=p_recording;
    IF v_session IS NOT NULL THEN RETURN QUERY SELECT s.* FROM braindump.get_ai_session(p_token,v_session) s; END IF;
END;
$$;
REVOKE ALL ON FUNCTION braindump.get_recording_chat(text,uuid) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.get_recording_chat(text,uuid) TO bd_web;
