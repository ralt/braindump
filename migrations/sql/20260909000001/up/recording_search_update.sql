-- Maintain weighted search data in the recording write transaction.
-- Trigger-only invoker; row locking and retries belong to the calling write.
CREATE OR REPLACE FUNCTION public.recording_search_update()
RETURNS trigger LANGUAGE plpgsql
SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    NEW.search_vector :=
        setweight(to_tsvector('english', coalesce(NEW.title, '')), 'A') ||
        setweight(to_tsvector('english', coalesce(NEW.transcription, '')), 'B');
    RETURN NEW;
END;
$$;
