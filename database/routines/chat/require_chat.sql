-- Private chat lock order: actor, recording, session. Owner derives only from recording.
CREATE OR REPLACE FUNCTION braindump.require_chat(p_token text, p_id uuid)
RETURNS uuid LANGUAGE plpgsql VOLATILE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_recording uuid; v_actor uuid;
BEGIN
    SELECT s.recording_id INTO v_recording FROM public.ai_session s WHERE s.id=p_id;
    v_actor:=braindump.require_recording(p_token,v_recording);
    PERFORM s.id FROM public.ai_session s WHERE s.id=p_id AND s.recording_id=v_recording FOR UPDATE;
    IF NOT FOUND THEN RAISE EXCEPTION 'chat_not_found' USING ERRCODE='P0002'; END IF;
    RETURN v_actor;
END;
$$;
REVOKE ALL ON FUNCTION braindump.require_chat(text,uuid) FROM PUBLIC;
