-- Trigger-only identity invariant. Even an accidental privileged update cannot reassign accepted audio.
CREATE OR REPLACE FUNCTION public.immutable_recording_identity()
RETURNS trigger LANGUAGE plpgsql SET search_path=pg_catalog,pg_temp
AS $$
BEGIN
    IF NEW.id IS DISTINCT FROM OLD.id OR NEW.owner_id IS DISTINCT FROM OLD.owner_id OR NEW.audio_file_path IS DISTINCT FROM OLD.audio_file_path THEN
        RAISE EXCEPTION 'recording_identity_is_immutable' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
REVOKE ALL ON FUNCTION public.immutable_recording_identity() FROM PUBLIC;
