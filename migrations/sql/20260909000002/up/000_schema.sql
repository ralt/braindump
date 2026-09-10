ALTER TABLE public."user" ADD COLUMN enabled boolean NOT NULL DEFAULT true;
ALTER TABLE public."user" ADD COLUMN credential_revision bigint NOT NULL DEFAULT 1;
ALTER TABLE public."user" ADD COLUMN oidc_issuer text;
-- Existing identities require an explicitly verified issuer before OIDC sign-in resumes.
CREATE UNIQUE INDEX user_oidc_identity ON public."user" (oidc_issuer, oidc_subject);
CREATE TABLE braindump.auth_session (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    token_digest bytea NOT NULL UNIQUE,
    user_id uuid NOT NULL REFERENCES public."user"(id),
    credential_revision bigint NOT NULL,
    authentication_method text NOT NULL CHECK (authentication_method IN ('password', 'oidc')),
    created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
    expires_at timestamptz NOT NULL,
    revoked_at timestamptz,
    CHECK (expires_at > created_at)
);
CREATE INDEX auth_session_user ON braindump.auth_session(user_id);
REVOKE ALL ON braindump.auth_session FROM PUBLIC;

DROP INDEX public.uniq_8d93d649_oidc_subject;
GRANT USAGE ON SCHEMA braindump TO bd_web, bd_oidc, bd_provider, bd_worker, bd_provision;
REVOKE ALL ON public."user", braindump.auth_session FROM bd_web, bd_oidc, bd_provider, bd_worker, bd_provision;

ALTER TABLE public.recording ADD COLUMN attempt_token uuid;
ALTER TABLE public.recording ADD COLUMN attempt_deadline timestamptz;
ALTER TABLE public.recording ADD COLUMN next_dispatch_at timestamptz DEFAULT clock_timestamp();
-- Old workers are stopped at cutover; their unfinished attempts become reclaimable pending work.
UPDATE public.recording SET status='pending' WHERE status='transcribing';
ALTER TABLE public.recording ADD CONSTRAINT recording_state CHECK (status IN ('pending','transcribing','completed','failed'));
ALTER TABLE public.recording ADD CONSTRAINT recording_attempt CHECK ((status='transcribing') = (attempt_token IS NOT NULL AND attempt_deadline IS NOT NULL));
CREATE UNIQUE INDEX recording_audio_path ON public.recording(audio_file_path);
CREATE TABLE braindump.recording_usage (
    recording_id uuid PRIMARY KEY,
    user_id uuid NOT NULL REFERENCES public."user"(id),
    accepted_at timestamptz NOT NULL,
    charged_seconds bigint NOT NULL CHECK(charged_seconds >= 0),
    payload_fingerprint bytea NOT NULL
);
CREATE INDEX recording_usage_window ON braindump.recording_usage(user_id,accepted_at);
INSERT INTO braindump.recording_usage
SELECT id,owner_id,created_at AT TIME ZONE 'UTC',braindump.recording_charge_seconds(file_size_bytes,coalesce(duration_seconds,0)),
    public.digest(jsonb_build_array(title,audio_file_path,mime_type,file_size_bytes,duration_seconds)::text,'sha256') FROM public.recording;
CREATE TABLE braindump.external_work (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    dedupe_key text NOT NULL UNIQUE,
    kind text NOT NULL CHECK(kind IN ('delete_audio','sync_search')),
    target text NOT NULL,
    generation bigint NOT NULL DEFAULT 1,
    due_at timestamptz NOT NULL DEFAULT clock_timestamp(),
    claim_token uuid,
    claim_deadline timestamptz,
    attempt_count integer NOT NULL DEFAULT 0,
    last_error text
);
CREATE INDEX external_work_due ON braindump.external_work(due_at);
CREATE TABLE braindump.configuration (
    singleton boolean PRIMARY KEY DEFAULT true CHECK(singleton),
    external_search boolean NOT NULL DEFAULT false
);
INSERT INTO braindump.configuration DEFAULT VALUES;
ALTER TABLE public.ai_session DROP CONSTRAINT fk_claude_recording;
ALTER TABLE public.ai_session ADD CONSTRAINT fk_ai_session_recording FOREIGN KEY(recording_id) REFERENCES public.recording(id) ON DELETE CASCADE;
REVOKE ALL ON public.recording, braindump.recording_usage, braindump.external_work, braindump.configuration FROM PUBLIC,bd_web,bd_oidc,bd_provider,bd_worker,bd_provision;

IF EXISTS (SELECT 1 FROM public.ai_session GROUP BY recording_id HAVING count(*)>1) THEN
    RAISE EXCEPTION 'Duplicate chats need explicit reconciliation before migration';
END IF;
IF EXISTS (SELECT 1 FROM public.ai_session s JOIN public.recording r ON r.id=s.recording_id WHERE s.user_id<>r.owner_id) THEN
    RAISE EXCEPTION 'Chat ownership audit failed';
END IF;
IF EXISTS (SELECT 1 FROM public.ai_session_skill l JOIN public.ai_session s ON s.id=l.ai_session_id JOIN public.skill k ON k.id=l.skill_id WHERE k.user_id<>s.user_id) THEN
    RAISE EXCEPTION 'Skill ownership audit failed';
END IF;
CREATE UNIQUE INDEX ai_session_recording ON public.ai_session(recording_id);
ALTER TABLE public.ai_session DROP COLUMN user_id;
ALTER TABLE public.ai_session ADD COLUMN next_message_sequence bigint NOT NULL DEFAULT 0;
ALTER TABLE public.ai_message ADD COLUMN sequence bigint;
WITH numbered AS (SELECT id,row_number() OVER(PARTITION BY session_id ORDER BY created_at,id) AS sequence FROM public.ai_message)
UPDATE public.ai_message m SET sequence=n.sequence FROM numbered n WHERE n.id=m.id;
ALTER TABLE public.ai_message ALTER COLUMN sequence SET NOT NULL;
ALTER TABLE public.ai_message ADD CONSTRAINT ai_message_order UNIQUE(session_id,sequence);
ALTER TABLE public.ai_message ADD CONSTRAINT ai_message_session_identity UNIQUE(id,session_id);
UPDATE public.ai_session s SET next_message_sequence=coalesce((SELECT max(m.sequence) FROM public.ai_message m WHERE m.session_id=s.id),0);
CREATE TABLE braindump.ai_turn (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    session_id uuid NOT NULL REFERENCES public.ai_session(id) ON DELETE CASCADE,
    request_id uuid NOT NULL,
    state text NOT NULL CHECK(state IN ('running','completed','failed','cancelled','abandoned')),
    completion_digest bytea,
    result_digest bytea,
    deadline timestamptz NOT NULL,
    user_message_id uuid NOT NULL,
    assistant_message_id uuid,
    UNIQUE(session_id,request_id),
    FOREIGN KEY(user_message_id,session_id) REFERENCES public.ai_message(id,session_id) DEFERRABLE INITIALLY DEFERRED,
    FOREIGN KEY(assistant_message_id,session_id) REFERENCES public.ai_message(id,session_id) DEFERRABLE INITIALLY DEFERRED
);
CREATE UNIQUE INDEX ai_turn_one_running ON braindump.ai_turn(session_id) WHERE state='running';
CREATE INDEX ai_turn_deadline ON braindump.ai_turn(deadline) WHERE state='running';
REVOKE ALL ON public.ai_session,public.ai_message,public.skill,public.ai_session_skill,braindump.ai_turn FROM PUBLIC,bd_web,bd_oidc,bd_provider,bd_worker,bd_provision;
