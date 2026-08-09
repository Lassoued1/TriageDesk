/**
 * Live first-response countdown (FR-3.3).
 *
 * The server renders the deadline as an absolute timestamp and this recomputes
 * the label every 30 seconds, so a board left open on a wall screen keeps
 * telling the truth instead of freezing on the value it was rendered with.
 *
 * Unit words come from Blade, so they stay in the lang files (FR-6.3).
 */
export default function slaBadge(config) {
    return {
        label: '',
        overdue: false,
        timer: null,

        init() {
            this.tick();
            this.timer = setInterval(() => this.tick(), 30_000);
        },

        destroy() {
            if (this.timer) clearInterval(this.timer);
        },

        tick() {
            const remaining = new Date(config.dueAt).getTime() - Date.now();

            this.overdue = remaining < 0;
            this.label = this.overdue
                ? `${config.overdue} ${this.humanise(-remaining)}`
                : `${config.due} ${this.humanise(remaining)}`;
        },

        /**
         * Two units at most: "2 d 4 h", "4 h 15 min", "15 min". Below a minute
         * the badge reads "0 min" rather than counting seconds — a
         * first-response target is not a stopwatch.
         */
        humanise(ms) {
            const minutes = Math.floor(ms / 60_000);
            const days = Math.floor(minutes / 1440);
            const hours = Math.floor((minutes % 1440) / 60);
            const mins = minutes % 60;

            if (days > 0) return `${days} ${config.units.day} ${hours} ${config.units.hour}`;
            if (hours > 0) return `${hours} ${config.units.hour} ${mins} ${config.units.minute}`;

            return `${mins} ${config.units.minute}`;
        },
    };
}
