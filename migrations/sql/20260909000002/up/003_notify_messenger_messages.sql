-- Wake Messenger after a committed queue write. Durable messages survive missed notifications.
-- Trigger-only invoker; no additional locks. Duplicate notifications are harmless.
CREATE OR REPLACE FUNCTION public.notify_messenger_messages()
RETURNS trigger LANGUAGE plpgsql
SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    PERFORM pg_notify('messenger_messages', NEW.queue_name::text);
    RETURN NEW;
END;
$$;
