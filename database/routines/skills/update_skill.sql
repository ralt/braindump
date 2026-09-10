-- User command: validates the login and current ownership inside its transaction.
CREATE OR REPLACE FUNCTION braindump.update_skill(p_token text, p_id uuid, p_name text, p_instructions text)
RETURNS uuid LANGUAGE plpgsql VOLATILE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    RETURN braindump.write_skill(p_token,p_id,p_name,p_instructions,false);
END;
$$;
REVOKE ALL ON FUNCTION braindump.update_skill(text,uuid,text,text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.update_skill(text,uuid,text,text) TO bd_web;
