-- Private chat read ownership derives from its recording, without a row lock.
CREATE OR REPLACE FUNCTION braindump.read_chat_owner(p_token text, p_id uuid)
RETURNS uuid LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_actor uuid := braindump.read_actor(p_token);
BEGIN
    IF NOT EXISTS(SELECT 1 FROM public.ai_session s JOIN public.recording r ON r.id=s.recording_id WHERE s.id=p_id AND r.owner_id=v_actor) THEN
        RAISE EXCEPTION 'chat_not_found' USING ERRCODE='P0002';
    END IF;
    RETURN v_actor;
END;
$$;
REVOKE ALL ON FUNCTION braindump.read_chat_owner(text,uuid) FROM PUBLIC;
