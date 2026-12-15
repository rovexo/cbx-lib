/**
 * @module configbox/poller
 *
 * A small, reusable driver for long-running server jobs done in bounded steps: it calls a "step"
 * function that advances the job by one unit and returns a promise, reads progress out of each
 * response, updates a progress callback, and stops when the job reports done. It is resilient to a
 * step timing out or failing on the network - it retries the step, which the caller must make
 * idempotent (each step should advance "the next remaining unit", so a repeat is harmless).
 *
 * This is deliberately transport-agnostic: pass any step() returning a thenable. The charset fixer
 * uses it with configbox/server.makeRequest, but anything with the same shape works.
 */
define(['cbj'], function(cbj) {
	"use strict";

	var module = {

		/**
		 * @param {object}   opts
		 * @param {function} opts.step       - () => thenable resolving to a response object (one unit of work)
		 * @param {function} opts.readState  - (resp) => {doneCount:int, total:int, label:string, finished:bool, error:string|null}
		 * @param {function=} opts.onProgress - (state) => void, after each successful step
		 * @param {function=} opts.onDone     - (state) => void, when readState reports finished
		 * @param {function=} opts.onError    - (message) => void, on a hard failure (retries exhausted, server error, or a stall)
		 * @param {number=}  opts.retries    - network-failure retries per step before giving up (default 3)
		 * @param {number=}  opts.retryDelay - ms between retries (default 1500)
		 */
		run: function(opts) {

			var retriesLeft = (typeof opts.retries === 'number') ? opts.retries : 3;
			var retryDelay = (typeof opts.retryDelay === 'number') ? opts.retryDelay : 1500;

			// Stall guard: if doneCount fails to advance across this many consecutive steps, bail out
			// rather than loop forever (e.g. a table that silently won't convert).
			var maxStalls = 3;
			var stalls = 0;
			var lastDoneCount = -1;

			function fail(message) {
				if (opts.onError) {
					opts.onError(message);
				}
			}

			function once(attemptRetries) {

				var promise;
				try {
					promise = opts.step();
				}
				catch (e) {
					fail(String(e));
					return;
				}

				promise.then(
					function(resp) {

						var state;
						try {
							state = opts.readState(resp);
						}
						catch (e) {
							fail('Could not read progress from the server response.');
							return;
						}

						if (state.error) {
							fail(state.error);
							return;
						}

						if (opts.onProgress) {
							opts.onProgress(state);
						}

						if (state.finished) {
							if (opts.onDone) {
								opts.onDone(state);
							}
							return;
						}

						// Advance / stall detection
						if (state.doneCount > lastDoneCount) {
							lastDoneCount = state.doneCount;
							stalls = 0;
						}
						else {
							stalls++;
							if (stalls >= maxStalls) {
								fail('The conversion stopped making progress. Please try again.');
								return;
							}
						}

						// Fresh step gets the full retry budget again
						once(retriesLeft);
					},
					function() {
						// Network/timeout failure. The step is idempotent, so retry after a short wait;
						// (for a long ALTER the server keeps working and the next step sees it done).
						if (attemptRetries > 0) {
							window.setTimeout(function() { once(attemptRetries - 1); }, retryDelay);
						}
						else {
							fail('The server did not respond. Please check your connection and try again.');
						}
					}
				);
			}

			once(retriesLeft);
		}

	};

	return module;

});
