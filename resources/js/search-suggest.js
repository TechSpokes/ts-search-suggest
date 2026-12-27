/**
 * Search suggestions for WordPress search forms.
 *
 * Replaces the bundled jQuery "suggest" plugin, which cannot report a failed request,
 * shows responses in arrival order and builds a regular expression from typed text.
 * Every failure here leaves the ordinary search form working.
 *
 * Nothing is logged: queries, titles and tokens stay out of the console.
 */
(function () {
    'use strict';

    var SUGGEST_TIMEOUT = 8000;
    var SELECT_TIMEOUT = 5000;
    var config = window.searchSuggest;
    var refreshing = null;
    var tokens;

    if (!config || !window.fetch || !window.URL || !window.AbortController) {
        return;
    }

    tokens = {
        suggestionsId: new URL(config.suggestionsUrl, window.location.href).searchParams.get('id'),
        selectId: config.selectId
    };

    function request(url, options, timeout, controller) {
        var timer = window.setTimeout(function () {
            controller.abort();
        }, timeout);

        options.signal = controller.signal;
        options.credentials = 'same-origin';

        return window.fetch(url, options).then(function (response) {
            return response.text().then(function (body) {
                return {status: response.status, body: body.trim()};
            });
        }).finally(function () {
            window.clearTimeout(timer);
        });
    }

    // One refresh at a time, shared by every operation that needs it.
    function refreshTokens() {
        var url;

        if (!refreshing) {
            url = new URL(config.selectUrl, window.location.href);
            // Written out because pages cached by older versions cannot supply it.
            url.searchParams.set('action', 'get_search_suggest_tokens');
            url.searchParams.set('_', Date.now());

            refreshing = request(url.href, {cache: 'no-store'}, SELECT_TIMEOUT, new AbortController())
                .then(function (result) {
                    var data = JSON.parse(result.body).data;
                    if (result.status !== 200 || !data.suggestionsId || !data.selectId) {
                        throw new Error('refresh failed');
                    }
                    tokens = data;
                })
                .finally(function () {
                    refreshing = null;
                });
        }

        return refreshing;
    }

    /**
     * Sends a request and repeats it once, only when WordPress rejected the nonce
     * (status 403 with body "-1"). Other refusals, such as a firewall page or a
     * rate limit, are returned as they are.
     */
    function withToken(name, send) {
        var used = tokens[name];

        return send(used).then(function (result) {
            if (result.status !== 403 || result.body !== '-1') {
                return result;
            }
            // Another operation may have refreshed while this one was in flight.
            return (tokens[name] === used ? refreshTokens() : Promise.resolve()).then(function () {
                return send(tokens[name]);
            });
        });
    }

    // Titles arrive HTML-escaped. A parsed document is inert: nothing in it runs or loads.
    function decode(line) {
        return new DOMParser().parseFromString(line, 'text/html').body.textContent.trim();
    }

    // The address comes from get_permalink(), which plugins may point at another domain
    // or make root-relative. Anything else, such as an error page, is not followed.
    function safeUrl(value) {
        return /^(https?:\/\/|\/(?![\/\\]))[^\s<>"]*$/i.test(value) ? value : null;
    }

    function highlight(item, title, query) {
        var lower = title.toLowerCase();
        var needle = query.toLowerCase();
        var from = 0;
        var at = lower.indexOf(needle);
        var mark;

        while (at !== -1) {
            item.appendChild(document.createTextNode(title.slice(from, at)));
            mark = document.createElement('span');
            mark.className = 'ac_match';
            mark.textContent = title.slice(at, at + needle.length);
            item.appendChild(mark);
            from = at + needle.length;
            at = lower.indexOf(needle, from);
        }
        item.appendChild(document.createTextNode(title.slice(from)));
    }

    function attach(input) {
        var list = document.createElement('ul');
        var timer = null;
        var controller = null;
        var sequence = 0; // anything started under an older number is ignored

        list.className = 'ac_results';
        document.body.appendChild(list);
        input.setAttribute('autocomplete', 'off');

        function hide() {
            list.style.display = 'none';
            list.textContent = '';
        }

        function cancel() {
            sequence++;
            window.clearTimeout(timer);
            if (controller) {
                controller.abort();
                controller = null;
            }
        }

        function position() {
            var box = input.getBoundingClientRect();
            list.style.top = (box.bottom + window.pageYOffset) + 'px';
            list.style.left = (box.left + window.pageXOffset) + 'px';
        }

        function current() {
            return list.style.display === 'block' ? list.querySelector('li.ac_over') : null;
        }

        function mark(item) {
            var old = list.querySelector('li.ac_over');
            if (old) {
                old.classList.remove('ac_over');
            }
            if (item) {
                item.classList.add('ac_over');
            }
        }

        function select(item) {
            var title = item.textContent;
            var form = input.form;
            var mine;

            cancel();
            hide();
            input.value = title;
            input.dispatchEvent(new Event('change', {bubbles: true}));

            if (!form) {
                return;
            }
            mine = sequence;

            function search() {
                if (mine !== sequence) {
                    return;
                }
                if (form.requestSubmit) {
                    form.requestSubmit();
                } else {
                    HTMLFormElement.prototype.submit.call(form);
                }
            }

            withToken('selectId', function (token) {
                return request(config.selectUrl, {
                    method: 'POST',
                    body: new URLSearchParams({action: config.selectAction, id: token, title: title})
                }, SELECT_TIMEOUT, new AbortController());
            }).then(function (result) {
                var url = result.status === 200 ? safeUrl(result.body) : null;
                if (mine !== sequence) {
                    return;
                }
                if (url) {
                    window.location.assign(url);
                } else {
                    search();
                }
            }).catch(search);
        }

        function show(titles, query) {
            hide();
            titles.forEach(function (title) {
                var item = document.createElement('li');
                highlight(item, title, query);
                item.addEventListener('mouseover', function () {
                    mark(item);
                });
                item.addEventListener('click', function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    select(item);
                });
                list.appendChild(item);
            });
            if (titles.length) {
                position();
                list.style.display = 'block';
            }
        }

        function suggest() {
            var query = input.value.trim();
            var mine = sequence;

            // Pages cached by older versions carry no minimum. The server applies it anyway.
            if (query.length < (Number(config.minChars) || 1)) {
                return;
            }

            withToken('suggestionsId', function (token) {
                var url = new URL(config.suggestionsUrl, window.location.href);
                url.searchParams.set('id', token);
                url.searchParams.set('q', query);
                if (mine !== sequence) {
                    return Promise.reject(new Error('superseded'));
                }
                controller = new AbortController();
                return request(url.href, {}, SUGGEST_TIMEOUT, controller);
            }).then(function (result) {
                // A challenge or error page answering 200 starts with "<"; titles are escaped.
                if (mine !== sequence || result.status !== 200 || result.body.charAt(0) === '<') {
                    return;
                }
                // A token refresh can finish after the visitor has left the field.
                if (document.activeElement === input) {
                    show(result.body.split('\n').map(decode).filter(Boolean), query);
                }
            }).catch(function () {
                // Suggestions are optional. The form still submits normally.
            });
        }

        input.addEventListener('input', function () {
            cancel();
            hide();
            timer = window.setTimeout(suggest, Number(config.suggestDelay) || 0);
        });

        input.addEventListener('keydown', function (event) {
            var visible = list.style.display === 'block';
            var item = current();
            var next;

            if (visible && (event.key === 'ArrowDown' || event.key === 'ArrowUp')) {
                if (event.key === 'ArrowDown') {
                    next = item ? item.nextElementSibling : list.firstElementChild;
                } else {
                    next = item ? item.previousElementSibling : list.lastElementChild;
                }
                mark(next);
            } else if (visible && event.key === 'Escape') {
                cancel();
                hide();
            } else if (item && (event.key === 'Enter' || event.key === 'Tab')) {
                select(item);
            } else {
                if (event.key === 'Enter') {
                    cancel();
                }
                return;
            }

            event.preventDefault();
            event.stopPropagation();
        });

        // Keeps focus in the field while a row is being clicked.
        list.addEventListener('mousedown', function (event) {
            event.preventDefault();
        });

        // Stops pending suggestions only. A selection already made still completes.
        input.addEventListener('blur', function () {
            window.clearTimeout(timer);
            if (controller) {
                controller.abort();
                controller = null;
            }
            hide();
        });

        window.addEventListener('resize', position);
    }

    function init() {
        Array.prototype.forEach.call(document.querySelectorAll('#s,[name="s"]'), attach);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
