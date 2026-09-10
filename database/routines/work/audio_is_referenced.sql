-- Worker-only reconciliation command. No HTTP access; short transaction, bounded batches.
CREATE OR REPLACE FUNCTION braindump.audio_is_referenced(p_path text)
RETURNS boolean LANGUAGE plpgsql VOLATILE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    RETURN EXISTS(SELECT 1 FROM public.recording r WHERE r.audio_file_path=p_path);
END;
$$;
REVOKE ALL ON FUNCTION braindump.audio_is_referenced(text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.audio_is_referenced(text) TO bd_worker;
