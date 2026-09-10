import { Controller } from '@hotwired/stimulus'

// Whisper resamples everything to 16 kHz mono before transcribing, so anything above that
// band is encoded and stored for nothing. 24 kbps is about the cheapest Opus setting that
// still gives the full ~8 kHz of wideband speech Whisper expects; going lower drops to
// narrowband and starts costing accuracy on fricatives. Left unset, browsers pick
// ~128 kbps, which capped recordings at roughly 25 minutes.
const AUDIO_BITS_PER_SECOND = 24000

export default class extends Controller {
    static targets = ['title', 'microphone', 'startBtn', 'pauseBtn', 'stopBtn', 'status', 'timer', 'fileSize', 'uploadStatus', 'sizeWarning', 'sizeWarningUrgent', 'waveform']
    static values = {
        uploadUrl: String,
        maxFileSize: Number,
    }

    mediaRecorder = null
    chunks = []
    timerInterval = null
    startTime = null
    elapsedSeconds = 0
    totalSize = 0
    audioContext = null
    analyser = null
    animationId = null
    // Wall-clock time is not recorded time once pausing exists: the encoder emits nothing
    // while paused, so the timer and the remaining-time estimate both have to discount it or
    // they drift further apart from the audio the longer someone leaves a recording parked.
    pausedTotalMs = 0
    pauseStartedAt = null

    async connect() {
        await this.loadMicrophones()
    }

    async loadMicrophones() {
        try {
            await navigator.mediaDevices.getUserMedia({ audio: true })
            const devices = await navigator.mediaDevices.enumerateDevices()
            const audioInputs = devices.filter(d => d.kind === 'audioinput')

            this.microphoneTarget.innerHTML = ''
            audioInputs.forEach(device => {
                const option = document.createElement('option')
                option.value = device.deviceId
                option.textContent = device.label || `Microphone ${audioInputs.indexOf(device) + 1}`
                this.microphoneTarget.appendChild(option)
            })
        } catch (err) {
            this.microphoneTarget.innerHTML = '<option>Microphone access denied</option>'
        }
    }

    async start() {
        const deviceId = this.microphoneTarget.value
        if (!deviceId) return

        try {
            const stream = await navigator.mediaDevices.getUserMedia({
                // channelCount is an "ideal" constraint, not exact — a device that can only
                // deliver stereo still works, it just costs more bytes.
                audio: { deviceId: { exact: deviceId }, channelCount: 1 }
            })

            this.uploadRequestId = crypto.randomUUID()
        this.chunks = []
            this.totalSize = 0
            this.pausedTotalMs = 0
            this.pauseStartedAt = null

            this.mediaRecorder = new MediaRecorder(stream, {
                mimeType: this.getSupportedMimeType(),
                audioBitsPerSecond: AUDIO_BITS_PER_SECOND,
            })

            this.mediaRecorder.ondataavailable = (e) => {
                if (e.data.size > 0) {
                    this.chunks.push(e.data)
                    this.totalSize += e.data.size

                    this.updateRemaining()

                    // Size warnings
                    if (this.totalSize >= this.maxFileSizeValue * 0.9) {
                        this.showTarget('sizeWarningUrgent')
                        this.hideTarget('sizeWarning')
                    } else if (this.totalSize >= this.maxFileSizeValue * 0.75) {
                        this.showTarget('sizeWarning')
                    }

                    if (this.totalSize >= this.maxFileSizeValue) {
                        this.stop()
                    }
                }
            }

            this.mimeType = this.mediaRecorder.mimeType
            this.mediaRecorder.onstop = () => this.handleStop()

            this.mediaRecorder.start(1000)

            this.startTime = Date.now()
            this.timerInterval = setInterval(() => this.updateTimer(), 1000)

            this.startBtnTarget.disabled = true
            this.stopBtnTarget.disabled = false
            this.setPauseButton(false)
            this.showTarget('status')
            this.statusTarget.className = 'alert alert-warning'

            // Start waveform visualization
            this.startWaveform(stream)
        } catch (err) {
            alert('Could not start recording: ' + err.message)
        }
    }

    /**
     * One button for both directions: while recording there is exactly one thing you can do to
     * it besides stopping, so a separate disabled Resume button would only ever be noise.
     */
    togglePause() {
        if (!this.mediaRecorder) return

        if (this.mediaRecorder.state === 'recording') {
            this.mediaRecorder.pause()
            this.pauseStartedAt = Date.now()
            this.setPauseButton(true)
            this.statusTarget.className = 'alert'
            // Freeze the trace instead of letting it run: the mic track stays live while
            // paused, so an animated waveform would keep reacting to the room and read as
            // "still recording" — the one thing the user just asked it not to be.
            this.freezeWaveform()
            this.updateTimer()
        } else if (this.mediaRecorder.state === 'paused') {
            this.pausedTotalMs += Date.now() - this.pauseStartedAt
            this.pauseStartedAt = null
            this.mediaRecorder.resume()
            this.setPauseButton(false)
            this.statusTarget.className = 'alert alert-warning'
            this.thawWaveform()
        }
    }

    setPauseButton(paused) {
        if (!this.hasPauseBtnTarget) return
        this.pauseBtnTarget.disabled = this.mediaRecorder === null
        this.pauseBtnTarget.textContent = paused ? 'Resume' : 'Pause'
        this.pauseBtnTarget.setAttribute('aria-pressed', String(paused))
    }

    /** Recorded milliseconds — wall clock minus every stretch spent paused, including the current one. */
    recordedMs() {
        if (!this.startTime) return 0

        const open = this.pauseStartedAt === null ? 0 : Date.now() - this.pauseStartedAt

        return Date.now() - this.startTime - this.pausedTotalMs - open
    }

    stop() {
        // Captured here rather than in handleStop(): onstop fires asynchronously, so measuring
        // there would fold the encoder's flush time into the reported length.
        this.elapsedSeconds = Math.round(this.recordedMs() / 1000)

        if (this.mediaRecorder && this.mediaRecorder.state !== 'inactive') {
            this.mediaRecorder.stop()
            this.mediaRecorder.stream.getTracks().forEach(t => t.stop())
        }
        clearInterval(this.timerInterval)
        this.mediaRecorder = null
        this.pauseStartedAt = null
        this.startBtnTarget.disabled = false
        this.stopBtnTarget.disabled = true
        this.setPauseButton(false)
        this.stopWaveform()
        this.hideTarget('sizeWarning')
        this.hideTarget('sizeWarningUrgent')
    }

    async handleStop() {
        // Read from the saved value rather than the recorder: onstop fires asynchronously, and
        // stop() has already dropped the recorder by the time we get here.
        const blob = new Blob(this.chunks, { type: this.mimeType })
        // Empty title is intentional — the backend leaves it blank so the
        // transcription handler can auto-generate one once Whisper is done.
        const title = this.titleTarget.value.trim()

        this.statusTarget.textContent = 'Uploading...'

        const formData = new FormData()
        formData.append('audio', blob, 'recording.webm')
        formData.append('title', title)
        // The server can't derive this: it has no ffmpeg, and the file is deleted once
        // transcribed, so the browser is the only place that ever knows the length.
        formData.append('duration', String(this.elapsedSeconds))

        try {
            const response = await fetch(this.uploadUrlValue, {
                method: 'POST',
                headers: { 'Idempotency-Key': this.uploadRequestId ||= crypto.randomUUID() },
                body: formData,
                redirect: 'manual',
            })

            // The firewall returns a 302/303 to /login when the session has
            // expired. fetch with redirect:'manual' surfaces that as an opaque
            // redirect (response.type === 'opaqueredirect') so we can react
            // explicitly instead of trying to parse the login page as JSON.
            if (response.type === 'opaqueredirect' || response.status === 401) {
                this.showTarget('uploadStatus')
                this.uploadStatusTarget.className = 'alert alert-error'
                this.uploadStatusTarget.innerHTML =
                    'Your session expired before the upload finished. ' +
                    '<a href="/login">Log in again</a> — your audio is still in this browser tab, you can re-upload after.'
                return
            }

            const data = await response.json()

            if (response.ok) {
                this.showTarget('uploadStatus')
                this.uploadStatusTarget.textContent = 'Upload successful! Redirecting...'
                this.uploadStatusTarget.className = 'alert alert-success'
                this.hideTarget('status')
                window.location.href = data.redirect
            } else {
                this.showTarget('uploadStatus')
                this.uploadStatusTarget.className = 'alert alert-error'
                this.uploadStatusTarget.textContent = 'Upload failed: ' + data.error
            }
        } catch (err) {
            this.showTarget('uploadStatus')
            this.uploadStatusTarget.className = 'alert alert-error'
            this.uploadStatusTarget.textContent = 'Upload failed: ' + err.message
        }
    }

    updateTimer() {
        const elapsed = Math.floor(this.recordedMs() / 1000)
        const hours = Math.floor(elapsed / 3600)
        const minutes = String(Math.floor((elapsed % 3600) / 60)).padStart(2, '0')
        const seconds = String(elapsed % 60).padStart(2, '0')
        // Recordings can now run past two hours, so roll over into an hours field rather
        // than counting minutes indefinitely.
        const clock = hours > 0
            ? `${hours}:${minutes}:${seconds}`
            : `${minutes}:${seconds}`

        // A stopped clock is ambiguous on its own — it reads the same as a broken one — so the
        // paused state is spelled out next to it.
        this.timerTarget.textContent = this.pauseStartedAt === null ? clock : `${clock} — paused`
    }

    /**
     * How much recording time is left, which is what you actually want to know mid-sentence.
     * Derived from the observed byte rate rather than the requested bitrate: browsers treat
     * audioBitsPerSecond as a hint, Opus is variable-rate, and the container adds overhead.
     * The measurement is too noisy in the first few seconds, so the nominal rate covers that.
     */
    updateRemaining() {
        const elapsed = this.recordedMs() / 1000
        const bytesPerSecond = elapsed >= 3 && this.totalSize > 0
            ? this.totalSize / elapsed
            : AUDIO_BITS_PER_SECOND / 8

        const secondsLeft = Math.max(0, (this.maxFileSizeValue - this.totalSize) / bytesPerSecond)
        const usedMb = (this.totalSize / 1024 / 1024).toFixed(1)
        const maxMb = Math.round(this.maxFileSizeValue / 1024 / 1024)

        this.fileSizeTarget.textContent =
            ` - about ${this.formatRemaining(secondsLeft)} left (${usedMb} of ${maxMb} MB)`
    }

    formatRemaining(seconds) {
        const total = Math.round(seconds)
        const hours = Math.floor(total / 3600)
        const minutes = Math.floor((total % 3600) / 60)

        if (hours > 0) return `${hours}h ${String(minutes).padStart(2, '0')}m`
        if (minutes > 0) return `${minutes} min`
        return `${total}s`
    }

    getSupportedMimeType() {
        const types = ['audio/webm;codecs=opus', 'audio/webm', 'audio/ogg;codecs=opus', 'audio/mp4']
        for (const type of types) {
            if (MediaRecorder.isTypeSupported(type)) return type
        }
        return ''
    }

    // --- Waveform visualization ---

    startWaveform(stream) {
        if (!this.hasWaveformTarget) return

        this.audioContext = new (window.AudioContext || window.webkitAudioContext)()
        this.analyser = this.audioContext.createAnalyser()
        this.analyser.fftSize = 2048

        const source = this.audioContext.createMediaStreamSource(stream)
        source.connect(this.analyser)

        this.showTarget('waveform')
        this.drawWaveform()
    }

    drawWaveform() {
        const canvas = this.waveformTarget
        const ctx = canvas.getContext('2d')
        const bufferLength = this.analyser.frequencyBinCount
        const dataArray = new Uint8Array(bufferLength)

        // Match canvas resolution to display size. setTransform rather than scale because a
        // pause/resume cycle re-enters this method, and scale() would compound each time.
        canvas.width = canvas.offsetWidth * window.devicePixelRatio
        canvas.height = canvas.offsetHeight * window.devicePixelRatio
        ctx.setTransform(window.devicePixelRatio, 0, 0, window.devicePixelRatio, 0, 0)

        const width = canvas.offsetWidth
        const height = canvas.offsetHeight

        const draw = () => {
            this.animationId = requestAnimationFrame(draw)
            this.analyser.getByteTimeDomainData(dataArray)

            const styles = getComputedStyle(document.documentElement)
            ctx.fillStyle = styles.getPropertyValue('--waveform-bg').trim() || '#f0f0f4'
            ctx.fillRect(0, 0, width, height)

            ctx.lineWidth = 2
            ctx.strokeStyle = styles.getPropertyValue('--accent').trim() || '#4361ee'
            ctx.beginPath()

            const sliceWidth = width / bufferLength
            let x = 0

            for (let i = 0; i < bufferLength; i++) {
                const v = dataArray[i] / 128.0
                const y = (v * height) / 2

                if (i === 0) {
                    ctx.moveTo(x, y)
                } else {
                    ctx.lineTo(x, y)
                }
                x += sliceWidth
            }

            ctx.lineTo(width, height / 2)
            ctx.stroke()
        }

        draw()
    }

    /** Stops the animation but keeps the audio graph, so resuming doesn't rebuild it. */
    freezeWaveform() {
        if (this.animationId) {
            cancelAnimationFrame(this.animationId)
            this.animationId = null
        }
        if (this.hasWaveformTarget) {
            this.waveformTarget.classList.add('waveform-paused')
        }
    }

    thawWaveform() {
        if (!this.analyser || this.animationId) return

        if (this.hasWaveformTarget) {
            this.waveformTarget.classList.remove('waveform-paused')
        }
        this.drawWaveform()
    }

    stopWaveform() {
        if (this.animationId) {
            cancelAnimationFrame(this.animationId)
            this.animationId = null
        }
        if (this.audioContext) {
            this.audioContext.close()
            this.audioContext = null
        }
        this.analyser = null
        if (this.hasWaveformTarget) {
            this.hideTarget('waveform')
            this.waveformTarget.classList.remove('waveform-paused')
        }
    }

    // --- Helper methods for show/hide using CSS classes ---

    showTarget(name) {
        const target = this[`${name}Target`]
        if (target) target.classList.remove('hidden')
    }

    hideTarget(name) {
        const target = this[`${name}Target`]
        if (target) target.classList.add('hidden')
    }
}
