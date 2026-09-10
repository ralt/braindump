-- Atomic worker claim. At most one live attempt; replacement token fences an expired worker. PHP processing timeout must be below 40 minutes.
CREATE OR REPLACE FUNCTION braindump.claim_recording(p_id uuid)
RETURNS TABLE(id uuid,attempt_token uuid,audio_file_path text,title text) LANGUAGE plpgsql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    RETURN QUERY UPDATE public.recording r SET status='transcribing',attempt_token=gen_random_uuid(),
      attempt_deadline=clock_timestamp()+interval '40 minutes',updated_at=clock_timestamp() AT TIME ZONE 'UTC'
      WHERE r.id=p_id AND (r.status='pending' OR (r.status='transcribing' AND r.attempt_deadline<clock_timestamp()))
      RETURNING r.id,r.attempt_token,r.audio_file_path::text,r.title::text;
END;
$$;
REVOKE ALL ON FUNCTION braindump.claim_recording(uuid) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.claim_recording(uuid) TO bd_worker;
