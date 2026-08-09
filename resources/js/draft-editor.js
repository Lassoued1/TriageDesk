/**
 * S4 draft editor (FR-4.3): consumes the SSE draft stream in the browser.
 *
 * The endpoint answers text/event-stream and the contract is a POST (§6.5), so
 * EventSource is not usable — frames are read off the fetch() body and parsed
 * here. Deltas are appended to the editor as they arrive, which is the whole
 * point of the endpoint; citations and the grounded flag land at the end.
 *
 * Every user-facing string is passed in from Blade so translations stay in the
 * lang files (FR-6.3) rather than being duplicated in JavaScript.
 */
export default function draftEditor(config) {
    return {
        text: config.initialText,
        citations: config.initialCitations,
        grounded: config.initialGrounded,
        hasDraft: config.hasDraft,
        draftId: config.draftId,
        canned: config.canned,
        streaming: false,
        error: '',

        async generate() {
            this.streaming = true;
            this.error = '';
            this.text = '';
            this.citations = [];

            try {
                const response = await fetch(config.url, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        Accept: 'text/event-stream',
                    },
                });

                if (!response.ok) {
                    throw new Error(
                        response.status === 403 ? config.strings.forbidden : config.strings.generic,
                    );
                }

                await this.consume(response.body.getReader());
            } catch (e) {
                this.error = e.message || config.strings.generic;
            } finally {
                this.streaming = false;
            }
        },

        /**
         * Append a canned response rather than replace the body (FR-3.4):
         * picking a snippet must never discard work already in the editor.
         */
        insertCanned(index) {
            const snippet = this.canned[index];

            if (!snippet) return;

            this.text =
                this.text.trim() === ''
                    ? snippet.body
                    : `${this.text.replace(/\s+$/, '')}\n\n${snippet.body}`;
        },

        /**
         * Frames are separated by a blank line and can straddle chunk
         * boundaries, so the tail of each read is carried over rather than
         * parsed early.
         */
        async consume(reader) {
            const decoder = new TextDecoder();
            let buffer = '';

            for (;;) {
                const { done, value } = await reader.read();
                if (done) break;

                buffer += decoder.decode(value, { stream: true });

                let boundary;
                while ((boundary = buffer.indexOf('\n\n')) !== -1) {
                    this.handle(buffer.slice(0, boundary));
                    buffer = buffer.slice(boundary + 2);
                }
            }
        },

        handle(frame) {
            let event = '';
            let data = '';

            for (const line of frame.split('\n')) {
                if (line.startsWith('event: ')) event = line.slice(7).trim();
                if (line.startsWith('data: ')) data += line.slice(6);
            }

            if (!event || !data) return;

            const payload = JSON.parse(data);

            switch (event) {
                case 'delta':
                    this.text += payload.text;
                    break;
                case 'citations':
                    this.citations = payload.articles;
                    break;
                case 'done':
                    this.grounded = payload.grounded;
                    this.hasDraft = true;
                    // So the send that follows is attributed to this draft.
                    this.draftId = payload.draft_id;
                    break;
                case 'error':
                    this.error = payload.retryable
                        ? config.strings.retryable
                        : config.strings.generic;
                    break;
            }
        },
    };
}
