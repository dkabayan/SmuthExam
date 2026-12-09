// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Locks the quiz submit button on summary.php until the minimum attempt duration has elapsed.
 *
 * @module     quizaccess_smuthexam/locksubmit
 * @copyright  2026 SMA Plus Muthahhari
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define('quizaccess_smuthexam/locksubmit', [], function() {
    /**
     * Format seconds into HH:MM:SS or MM:SS.
     *
     * @param {number} totalSeconds
     * @returns {string}
     */
    function formatTime(totalSeconds) {
        var secs = Math.max(0, Math.ceil(totalSeconds));
        var hours = Math.floor(secs / 3600);
        var minutes = Math.floor((secs % 3600) / 60);
        var seconds = secs % 60;

        var pad = function(n) {
            return n < 10 ? '0' + n : '' + n;
        };

        if (hours > 0) {
            return pad(hours) + ':' + pad(minutes) + ':' + pad(seconds);
        }
        return pad(minutes) + ':' + pad(seconds);
    }

    return {
        /**
         * Initialize the submit lock countdown.
         *
         * @param {Object} config
         * @param {number} config.remaining Remaining seconds from server.
         * @param {string} config.lockedMessage Message shown while locked.
         * @param {string} config.unlockedMessage Message shown once unlocked.
         * @param {string} config.waitLabel Short wait label for button.
         */
        init: function(config) {
            var remaining = parseInt(config.remaining, 10) || 0;
            if (remaining <= 0) {
                return;
            }

            var endTime = Date.now() + (remaining * 1000);
            var isLocked = true;

            var submitForms = Array.prototype.slice.call(
                document.querySelectorAll('form[action*="processattempt.php"]')
            );
            var submitButtons = [];

            submitForms.forEach(function(form) {
                var btns = form.querySelectorAll('button[type="submit"], input[type="submit"]');
                btns.forEach(function(btn) {
                    submitButtons.push(btn);
                });
            });

            if (submitButtons.length === 0) {
                return;
            }

            // Create countdown banner above the submit section.
            var banner = document.createElement('div');
            banner.id = 'smuthmintime-banner';
            banner.className = 'alert alert-warning mt-3 mb-3 text-center';
            banner.setAttribute('role', 'alert');

            var msgSpan = document.createElement('span');
            msgSpan.textContent = config.lockedMessage + ' ';

            var timerStrong = document.createElement('strong');
            timerStrong.id = 'smuthmintime-countdown';
            timerStrong.style.fontSize = '1.15em';
            timerStrong.textContent = formatTime(remaining);

            banner.appendChild(msgSpan);
            banner.appendChild(timerStrong);

            var targetContainer = submitForms[0].closest('.submitbtns') || submitForms[0].parentNode;
            if (targetContainer && targetContainer.parentNode) {
                targetContainer.parentNode.insertBefore(banner, targetContainer);
            }

            // Block submit & click events while locked.
            var blockEvent = function(e) {
                if (isLocked) {
                    e.preventDefault();
                    e.stopImmediatePropagation();
                    return false;
                }
                return true;
            };

            submitForms.forEach(function(form) {
                form.addEventListener('submit', blockEvent, true);
            });

            var originalTexts = [];
            var observers = [];

            submitButtons.forEach(function(btn, idx) {
                originalTexts[idx] = btn.tagName === 'INPUT' ? btn.value : btn.textContent;
                btn.disabled = true;
                btn.classList.add('disabled');
                btn.setAttribute('aria-disabled', 'true');
                btn.addEventListener('click', blockEvent, true);

                // Re-apply disabled attribute if modified via DevTools while locked.
                if (typeof MutationObserver !== 'undefined') {
                    var obs = new MutationObserver(function() {
                        if (isLocked && !btn.disabled) {
                            btn.disabled = true;
                            btn.classList.add('disabled');
                            btn.setAttribute('aria-disabled', 'true');
                        }
                    });
                    obs.observe(btn, {attributes: true, attributeFilter: ['disabled', 'class']});
                    observers.push(obs);
                }
            });

            var updateButtonsLabel = function(timeStr) {
                submitButtons.forEach(function(btn, idx) {
                    var label = originalTexts[idx] + ' (' + config.waitLabel + ' ' + timeStr + ')';
                    if (btn.tagName === 'INPUT') {
                        btn.value = label;
                    } else {
                        btn.textContent = label;
                    }
                });
            };

            updateButtonsLabel(formatTime(remaining));

            var intervalId = window.setInterval(function() {
                var secondsLeft = (endTime - Date.now()) / 1000;

                if (secondsLeft <= 0) {
                    window.clearInterval(intervalId);
                    isLocked = false;

                    observers.forEach(function(obs) {
                        obs.disconnect();
                    });

                    submitForms.forEach(function(form) {
                        form.removeEventListener('submit', blockEvent, true);
                    });

                    submitButtons.forEach(function(btn, idx) {
                        btn.removeEventListener('click', blockEvent, true);
                        btn.disabled = false;
                        btn.classList.remove('disabled');
                        btn.removeAttribute('aria-disabled');
                        if (btn.tagName === 'INPUT') {
                            btn.value = originalTexts[idx];
                        } else {
                            btn.textContent = originalTexts[idx];
                        }
                    });

                    banner.className = 'alert alert-success mt-3 mb-3 text-center';
                    banner.textContent = config.unlockedMessage;
                } else {
                    var formatted = formatTime(secondsLeft);
                    timerStrong.textContent = formatted;
                    updateButtonsLabel(formatted);
                }
            }, 500);
        }
    };
});
