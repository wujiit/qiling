/**
 * 启灵主题验证码提供器脚本
 *
 * 统一封装主题滑块与阿里云验证码的加载、初始化和重置逻辑。
 */
(function (window, document) {
    'use strict';

    var instanceSeq = 0;
    var scriptLoader = null;
    var containerState = {};

    function getGlobalData() {
        return window.developerStarterData || {};
    }

    function getCaptchaData() {
        var globalData = getGlobalData();
        return globalData.captcha || {};
    }

    function getCaptchaText(key, fallback) {
        var captchaData = getCaptchaData();
        var i18n = captchaData && captchaData.i18n ? captchaData.i18n : {};
        if (typeof i18n[key] === 'string' && i18n[key] !== '') {
            return i18n[key];
        }
        return fallback;
    }

    function getProvider() {
        var captchaData = getCaptchaData();
        var provider = String(captchaData.provider || 'theme');
        if (provider === 'aliyun') {
            return 'aliyun';
        }
        if (provider === 'math') {
            return 'math';
        }
        return 'theme';
    }

    function getAjaxUrl() {
        var globalData = getGlobalData();
        if (globalData.ajaxUrl) {
            return String(globalData.ajaxUrl);
        }
        return '/wp-admin/admin-ajax.php';
    }

    function getScene(sceneType) {
        var captchaData = getCaptchaData();
        if (sceneType === 'search') {
            return String(captchaData.sceneSearch || '');
        }
        return String(captchaData.sceneAuth || '');
    }

    function getAliyunClientRegion() {
        var captchaData = getCaptchaData();
        var region = String(captchaData.aliyunRegion || '').toLowerCase();
        return region === 'sgp' ? 'sgp' : 'cn';
    }

    function setStatus(container, text) {
        if (!container) {
            return;
        }
        var statusNode = container.querySelector('.ds-aliyun-captcha-status');
        if (statusNode) {
            statusNode.textContent = text;
        }
    }

    function ensureAliyunScript(prefix, clientRegion) {
        var globalConfig = window.AliyunCaptchaConfig || {};
        if (prefix) {
            globalConfig.prefix = String(prefix);
        }
        globalConfig.region = clientRegion === 'sgp' ? 'sgp' : 'cn';
        window.AliyunCaptchaConfig = globalConfig;

        if (typeof window.initAliyunCaptcha === 'function') {
            return Promise.resolve(true);
        }
        if (scriptLoader) {
            return scriptLoader;
        }

        scriptLoader = new Promise(function (resolve, reject) {
            var captchaData = getCaptchaData();
            var src = String(captchaData.aliyunScript || 'https://o.alicdn.com/captcha-frontend/aliyunCaptcha/AliyunCaptcha.js');
            var script = document.createElement('script');
            script.src = src;
            script.async = true;
            script.onload = function () {
                if (typeof window.initAliyunCaptcha === 'function') {
                    resolve(true);
                } else {
                    scriptLoader = null;
                    reject(new Error('initAliyunCaptcha is unavailable'));
                }
            };
            script.onerror = function () {
                scriptLoader = null;
                reject(new Error('Failed to load Aliyun captcha script'));
            };
            document.head.appendChild(script);
        });

        return scriptLoader;
    }

    function normalizeCaptchaVerifyParam(rawValue) {
        if (rawValue === null || typeof rawValue === 'undefined') {
            return '';
        }
        if (typeof rawValue === 'string') {
            return rawValue;
        }
        if (typeof rawValue === 'object') {
            if (rawValue.captchaVerifyParam) {
                return String(rawValue.captchaVerifyParam);
            }
            if (rawValue.CaptchaVerifyParam) {
                return String(rawValue.CaptchaVerifyParam);
            }
            try {
                return JSON.stringify(rawValue);
            } catch (error) {
                return String(rawValue);
            }
        }
        return String(rawValue);
    }

    function verifyCaptchaOnServer(captchaVerifyParam, sceneId, nonceGetter) {
        var captchaData = getCaptchaData();
        var globalData = getGlobalData();
        var nonce = '';
        var normalizedVerifyParam = normalizeCaptchaVerifyParam(captchaVerifyParam);
        if (typeof nonceGetter === 'function') {
            nonce = String(nonceGetter() || '');
        }
        if (!nonce) {
            nonce = String(captchaData.verifyNonce || globalData.authNonce || '');
        }

        var formData = new FormData();
        formData.append('action', String(captchaData.verifyAction || 'developer_starter_captcha_verify'));
        formData.append('nonce', nonce);
        formData.append('captcha_verify_param', normalizedVerifyParam);
        formData.append('scene', sceneId || '');

        return fetch(getAjaxUrl(), {
            method: 'POST',
            body: formData,
            credentials: 'same-origin'
        }).then(function (response) {
            return response.json();
        });
    }

    function createAliyunMarkup(container, buttonText, waitingText) {
        instanceSeq += 1;
        var buttonId = 'ds-aliyun-captcha-button-' + instanceSeq;
        var elementId = 'ds-aliyun-captcha-element-' + instanceSeq;
        var stateKey = 'ds-aliyun-captcha-state-' + instanceSeq;

        container.classList.add('ds-captcha-provider-aliyun');
        container.setAttribute('data-ds-captcha-key', stateKey);
        container.innerHTML = ''
            + '<div class="ds-aliyun-captcha-wrap">'
            + '  <button type="button" id="' + buttonId + '" class="ds-aliyun-captcha-button">' + buttonText + '</button>'
            + '  <span class="ds-aliyun-captcha-status">' + waitingText + '</span>'
            + '  <div id="' + elementId + '" class="ds-aliyun-captcha-element" style="display:none;"></div>'
            + '</div>';

        return {
            buttonId: buttonId,
            elementId: elementId,
            stateKey: stateKey
        };
    }

    function attachAliyunCaptcha(container, options) {
        options = options || {};
        if (!container || getProvider() !== 'aliyun') {
            return Promise.resolve(false);
        }

        var captchaData = getCaptchaData();
        var prefix = String(options.prefix || captchaData.aliyunPrefix || '');
        var clientRegion = String(options.clientRegion || getAliyunClientRegion());
        var sceneId = String(options.sceneId || getScene(options.sceneType || 'auth'));
        var verifiedInput = options.verifiedInput || null;
        if (!verifiedInput && options.form) {
            verifiedInput = options.form.querySelector('.captcha-verified-input');
        }
        if (!verifiedInput) {
            var parentForm = container.closest('form');
            if (parentForm) {
                verifiedInput = parentForm.querySelector('.captcha-verified-input');
            }
        }
        if (!verifiedInput) {
            return Promise.resolve(false);
        }

        if (!prefix || !sceneId) {
            setStatus(container, options.configErrorText || getCaptchaText('configErrorText', '验证码配置不完整'));
            return Promise.resolve(false);
        }

        var waitingText = String(options.waitingText || getCaptchaText('waitingText', 'Click to complete verification'));
        var successText = String(options.successText || getCaptchaText('successText', 'Verification successful'));
        var failedText = String(options.failedText || getCaptchaText('failedText', 'Verification failed, please try again'));
        var verifyingText = String(options.verifyingText || getCaptchaText('verifyingText', 'Verifying...'));
        var buttonText = String(options.buttonText || getCaptchaText('buttonText', 'Click to verify'));
        var loadFailedText = String(options.loadFailedText || getCaptchaText('loadFailedText', '验证码脚本加载失败，请检查网络'));

        var nodes = createAliyunMarkup(container, buttonText, waitingText);
        verifiedInput.value = 'false';
        container.classList.remove('verified');
        var buttonNode = document.getElementById(nodes.buttonId);
        if (!buttonNode) {
            return Promise.resolve(false);
        }

        containerState[nodes.stateKey] = {
            waitingText: waitingText,
            userTriggered: false,
            instance: null
        };
        buttonNode.addEventListener('click', function () {
            if (containerState[nodes.stateKey]) {
                containerState[nodes.stateKey].userTriggered = true;
            }
        });

        return ensureAliyunScript(prefix, clientRegion).then(function () {
            return new Promise(function (resolve) {
                try {
                    var handleServerVerify = function (captchaVerifyParam) {
                        var normalizedParam = normalizeCaptchaVerifyParam(captchaVerifyParam);
                        if (!normalizedParam || normalizedParam === '{}' || normalizedParam === 'null' || normalizedParam === '[object Object]') {
                            setStatus(container, waitingText);
                            return Promise.resolve({
                                captchaResult: false,
                                bizResult: false
                            });
                        }

                        setStatus(container, verifyingText);
                        return verifyCaptchaOnServer(normalizedParam, sceneId, options.nonceGetter).then(function (payload) {
                            var ok = !!(payload && payload.success && payload.data && payload.data.token);
                            if (ok) {
                                verifiedInput.value = String(payload.data.token);
                                container.classList.add('verified');
                                setStatus(container, successText);
                                if (typeof options.onVerified === 'function') {
                                    options.onVerified(String(payload.data.token), payload);
                                }
                                resolve(true);
                                return {
                                    captchaResult: true,
                                    bizResult: true
                                };
                            }

                            verifiedInput.value = 'false';
                            container.classList.remove('verified');
                            setStatus(container, (payload && payload.data && payload.data.message) ? String(payload.data.message) : failedText);
                            return {
                                captchaResult: false,
                                bizResult: false
                            };
                        }).catch(function () {
                            verifiedInput.value = 'false';
                            container.classList.remove('verified');
                            setStatus(container, failedText);
                            return {
                                captchaResult: false,
                                bizResult: false
                            };
                        });
                    };

                    var compatOptions = {
                        prefix: prefix,
                        sceneId: sceneId,
                        SceneId: sceneId,
                        mode: options.mode || 'popup',
                        element: '#' + nodes.elementId,
                        button: '#' + nodes.buttonId,
                        success: function (captchaVerifyParam) {
                            return handleServerVerify(captchaVerifyParam);
                        },
                        captchaVerifyCallback: function (captchaVerifyParam) {
                            return handleServerVerify(captchaVerifyParam);
                        },
                        fail: function (result) {
                            var state = containerState[nodes.stateKey] || null;
                            if (!state || !state.userTriggered) {
                                return;
                            }
                            var code = '';
                            if (result && typeof result === 'object' && result.code) {
                                code = String(result.code);
                            }
                            setStatus(container, code ? (failedText + ' (' + code + ')') : failedText);
                        },
                        onError: function (errorInfo) {
                            var code = '';
                            if (errorInfo && typeof errorInfo === 'object' && errorInfo.code) {
                                code = String(errorInfo.code);
                            }
                            setStatus(container, code ? (failedText + ' (' + code + ')') : failedText);
                        },
                        getInstance: function (instance) {
                            if (containerState[nodes.stateKey]) {
                                containerState[nodes.stateKey].instance = instance || null;
                            }
                        },
                        onBizResultCallback: function () {}
                    };
                    var cfg = {
                        SceneId: sceneId,
                        sceneId: sceneId,
                        prefix: prefix,
                        captchaOptions: compatOptions
                    };
                    for (var key in compatOptions) {
                        if (Object.prototype.hasOwnProperty.call(compatOptions, key)) {
                            cfg[key] = compatOptions[key];
                        }
                    }

                    window.initAliyunCaptcha(cfg, function (instance) {
                        if (containerState[nodes.stateKey]) {
                            containerState[nodes.stateKey].instance = instance || null;
                        }
                        if (instance && typeof instance.init === 'function') {
                            instance.init();
                        }
                    });
                    resolve(true);
                } catch (error) {
                    if (window.console && typeof window.console.error === 'function') {
                        window.console.error('[Captcha] initAliyunCaptcha error:', error);
                    }
                    verifiedInput.value = 'false';
                    container.classList.remove('verified');
                    setStatus(container, failedText);
                    resolve(false);
                }
            });
        }).catch(function (error) {
            if (window.console && typeof window.console.error === 'function') {
                window.console.error('[Captcha] load Aliyun script failed:', error);
            }
            setStatus(container, loadFailedText);
            return false;
        });
    }

    function resetContainer(container, verifiedInput) {
        if (!container) {
            return;
        }
        if (verifiedInput) {
            verifiedInput.value = 'false';
        }
        container.classList.remove('verified');
        container.classList.remove('is-error');
        var stateKey = container.getAttribute('data-ds-captcha-key') || '';
        var state = stateKey ? (containerState[stateKey] || null) : null;
        if (state && state.type === 'math') {
            if (typeof state.reset === 'function') {
                state.reset();
            }
            return;
        }
        if (state) {
            state.userTriggered = false;
        }
        setStatus(container, state && state.waitingText ? state.waitingText : getCaptchaText('waitingText', 'Click to complete verification'));
    }

    function resetForm(form) {
        if (!form) {
            return;
        }
        var verifiedInputs = form.querySelectorAll('.captcha-verified-input');
        verifiedInputs.forEach(function (input) {
            input.value = 'false';
        });
        var containers = form.querySelectorAll('.slider-captcha.ds-captcha-provider-aliyun, .slider-captcha.ds-captcha-provider-math');
        containers.forEach(function (container) {
            resetContainer(container, null);
        });
    }

    function resolveRequestNonce(nonceGetter) {
        var captchaData = getCaptchaData();
        var globalData = getGlobalData();
        var nonce = '';
        if (typeof nonceGetter === 'function') {
            nonce = String(nonceGetter() || '');
        }
        if (!nonce) {
            nonce = String(captchaData.verifyNonce || globalData.authNonce || '');
        }
        return nonce;
    }

    function resolveVerifiedInput(container, options) {
        if (options.verifiedInput) {
            return options.verifiedInput;
        }
        if (options.form) {
            var fromForm = options.form.querySelector('.captcha-verified-input, input[name="captcha_verified"]');
            if (fromForm) {
                return fromForm;
            }
        }
        var parentForm = container ? container.closest('form') : null;
        return parentForm ? parentForm.querySelector('.captcha-verified-input, input[name="captcha_verified"]') : null;
    }

    function attachMathCaptcha(container, options) {
        options = options || {};
        if (!container || getProvider() !== 'math') {
            return Promise.resolve(false);
        }

        var verifiedInput = resolveVerifiedInput(container, options);
        if (!verifiedInput) {
            return Promise.resolve(false);
        }

        var existingKey = container.getAttribute('data-ds-captcha-key') || '';
        var existingState = existingKey ? (containerState[existingKey] || null) : null;
        if (container.dataset.dsMathCaptchaBound === '1' && existingState && existingState.type === 'math') {
            if (!verifiedInput.value || verifiedInput.value === 'false') {
                return existingState.loadChallenge();
            }
            return Promise.resolve(true);
        }

        var captchaData = getCaptchaData();
        var authFlow = getGlobalData().authFlow || {};
        var challengeAction = String(options.challengeAction || captchaData.challengeAction || authFlow.captchaChallengeAction || 'developer_starter_captcha_challenge');
        var verifyAction = String(options.verifyAction || captchaData.verifyAction || authFlow.captchaVerifyAction || 'developer_starter_captcha_verify');

        var placeholderText = String(options.placeholderText || getCaptchaText('mathPlaceholder', '输入计算结果'));
        var verifyButtonText = String(options.verifyButtonText || getCaptchaText('mathVerifyButton', '验证'));
        var verifiedButtonText = String(options.verifiedButtonText || getCaptchaText('mathVerifiedButton', '已通过'));
        var refreshLabelText = String(options.refreshLabelText || getCaptchaText('mathRefreshLabel', '换一题'));
        var loadingText = String(options.loadingText || getCaptchaText('mathLoadingText', '正在加载算术题...'));
        var loadFailedText = String(options.loadFailedText || getCaptchaText('mathLoadFailedText', '题目加载失败，点击刷新重试'));
        var emptyErrorText = String(options.emptyErrorText || getCaptchaText('mathEmptyError', '请输入计算结果'));
        var imageAltText = String(options.imageAltText || getCaptchaText('mathImageAlt', '算术验证码图片'));
        var waitingText = String(options.waitingText || getCaptchaText('mathWaitingText', '请输入计算结果并点击验证'));
        var verifyingText = String(options.verifyingText || getCaptchaText('verifyingText', '正在验证...'));
        var successText = String(options.successText || getCaptchaText('successText', '验证成功'));
        var failedText = String(options.failedText || getCaptchaText('failedText', '验证失败，请重试'));

        instanceSeq += 1;
        var stateKey = 'ds-math-captcha-state-' + instanceSeq;
        container.classList.add('ds-captcha-provider-math');
        container.classList.remove('verified', 'is-error', 'is-loading');
        container.setAttribute('data-ds-captcha-key', stateKey);
        container.dataset.dsMathCaptchaBound = '1';
        verifiedInput.value = 'false';

        container.innerHTML = '';

        var wrap = document.createElement('div');
        wrap.className = 'ds-math-captcha-wrap';

        var row = document.createElement('div');
        row.className = 'ds-math-captcha-row';

        var visual = document.createElement('div');
        visual.className = 'ds-math-captcha-visual';

        var imgBox = document.createElement('button');
        imgBox.type = 'button';
        imgBox.className = 'ds-math-captcha-img-box is-loading';
        imgBox.setAttribute('aria-label', refreshLabelText);
        imgBox.setAttribute('title', refreshLabelText);

        var img = document.createElement('img');
        img.className = 'ds-math-captcha-img';
        img.alt = imageAltText;
        img.decoding = 'async';

        var skeleton = document.createElement('span');
        skeleton.className = 'ds-math-captcha-skeleton';
        skeleton.textContent = loadingText;

        imgBox.appendChild(img);
        imgBox.appendChild(skeleton);

        var refreshBtn = document.createElement('button');
        refreshBtn.type = 'button';
        refreshBtn.className = 'ds-math-captcha-refresh';
        refreshBtn.setAttribute('aria-label', refreshLabelText);
        refreshBtn.setAttribute('title', refreshLabelText);
        refreshBtn.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>';

        visual.appendChild(imgBox);
        visual.appendChild(refreshBtn);

        var controls = document.createElement('div');
        controls.className = 'ds-math-captcha-controls';

        var input = document.createElement('input');
        input.type = 'text';
        input.className = 'ds-math-captcha-input';
        input.setAttribute('inputmode', 'numeric');
        input.setAttribute('pattern', '[0-9]*');
        input.maxLength = 4;
        input.autocomplete = 'off';
        input.placeholder = placeholderText;
        input.setAttribute('aria-label', placeholderText);

        var verifyBtn = document.createElement('button');
        verifyBtn.type = 'button';
        verifyBtn.className = 'ds-math-captcha-verify-btn';
        verifyBtn.textContent = verifyButtonText;

        controls.appendChild(input);
        controls.appendChild(verifyBtn);

        row.appendChild(visual);
        row.appendChild(controls);

        var statusNode = document.createElement('div');
        statusNode.className = 'ds-math-captcha-status';
        statusNode.setAttribute('aria-live', 'polite');
        statusNode.textContent = waitingText;

        wrap.appendChild(row);
        wrap.appendChild(statusNode);
        container.appendChild(wrap);

        var state = {
            type: 'math',
            challengeId: '',
            challengeSignature: '',
            challengeIssued: '',
            loadingPromise: null,
            verifying: false,
            loadChallenge: null,
            reset: null
        };
        containerState[stateKey] = state;

        function setMathStatus(text, tone) {
            statusNode.textContent = text || '';
            statusNode.classList.remove('is-success', 'is-error');
            if (tone === 'success') {
                statusNode.classList.add('is-success');
            } else if (tone === 'error') {
                statusNode.classList.add('is-error');
            }
        }

        function loadChallenge(loadOptions) {
            loadOptions = loadOptions || {};
            if (state.loadingPromise) {
                return state.loadingPromise;
            }

            verifiedInput.value = 'false';
            container.classList.remove('verified');
            if (!loadOptions.keepErrorState) {
                container.classList.remove('is-error');
            }
            container.classList.add('is-loading');
            imgBox.classList.add('is-loading');
            refreshBtn.classList.add('is-spinning');
            refreshBtn.disabled = true;
            imgBox.disabled = true;
            verifyBtn.disabled = true;
            verifyBtn.textContent = verifyButtonText;
            input.readOnly = false;
            input.value = '';
            state.challengeId = '';
            state.challengeSignature = '';
            state.challengeIssued = '';

            if (!loadOptions.keepMessage) {
                setMathStatus(loadingText, '');
            }

            var formData = new FormData();
            formData.append('action', challengeAction);
            formData.append('nonce', resolveRequestNonce(options.nonceGetter));

            state.loadingPromise = fetch(getAjaxUrl(), {
                method: 'POST',
                body: formData,
                credentials: 'same-origin'
            })
                .then(function (response) {
                    return response.json();
                })
                .then(function (payload) {
                    var data = payload && payload.success && payload.data ? payload.data : null;
                    if (!data || !data.challenge_id || !data.image_data) {
                        var errMsg = (payload && payload.data && payload.data.message) ? String(payload.data.message) : loadFailedText;
                        container.classList.add('is-error');
                        setMathStatus(errMsg, 'error');
                        return false;
                    }

                    state.challengeId = String(data.challenge_id || '');
                    state.challengeSignature = String(data.challenge_signature || '');
                    state.challengeIssued = String(data.challenge_issued || '');
                    img.src = String(data.image_data);
                    imgBox.classList.remove('is-loading');
                    verifyBtn.disabled = false;
                    if (!loadOptions.keepMessage) {
                        setMathStatus(waitingText, '');
                    }
                    return true;
                })
                .catch(function () {
                    container.classList.add('is-error');
                    setMathStatus(loadFailedText, 'error');
                    return false;
                })
                .then(function (ok) {
                    container.classList.remove('is-loading');
                    refreshBtn.classList.remove('is-spinning');
                    refreshBtn.disabled = false;
                    imgBox.disabled = false;
                    state.loadingPromise = null;
                    return ok;
                });

            return state.loadingPromise;
        }

        function verifyCurrentAnswer() {
            if (verifiedInput.value && verifiedInput.value !== 'false') {
                return;
            }
            if (state.verifying || state.loadingPromise) {
                return;
            }

            var answer = String(input.value || '').trim();
            if (!answer) {
                container.classList.add('is-error');
                setMathStatus(emptyErrorText, 'error');
                input.focus();
                return;
            }

            if (!state.challengeId || !state.challengeSignature || !state.challengeIssued) {
                loadChallenge();
                return;
            }

            state.verifying = true;
            verifyBtn.disabled = true;
            refreshBtn.disabled = true;
            imgBox.disabled = true;
            input.readOnly = true;
            verifyBtn.textContent = verifyingText;
            container.classList.remove('is-error');
            setMathStatus(verifyingText, '');

            var formData = new FormData();
            formData.append('action', verifyAction);
            formData.append('nonce', resolveRequestNonce(options.nonceGetter));
            formData.append('challenge_id', state.challengeId);
            formData.append('challenge_signature', state.challengeSignature);
            formData.append('challenge_issued', state.challengeIssued);
            formData.append('answer', answer);

            fetch(getAjaxUrl(), {
                method: 'POST',
                body: formData,
                credentials: 'same-origin'
            })
                .then(function (response) {
                    return response.json();
                })
                .then(function (payload) {
                    state.verifying = false;
                    var ok = !!(payload && payload.success && payload.data && payload.data.token);
                    if (ok) {
                        var token = String(payload.data.token);
                        verifiedInput.value = token;
                        container.classList.remove('is-error');
                        container.classList.add('verified');
                        verifyBtn.textContent = verifiedButtonText;
                        verifyBtn.disabled = true;
                        refreshBtn.disabled = true;
                        imgBox.disabled = true;
                        input.readOnly = true;
                        setMathStatus(successText, 'success');
                        if (typeof options.onVerified === 'function') {
                            options.onVerified(token, payload);
                        }
                        return;
                    }

                    verifiedInput.value = 'false';
                    container.classList.remove('verified');
                    container.classList.add('is-error');
                    var errCode = (payload && payload.data && payload.data.code) ? String(payload.data.code) : '';
                    var errMsg = (payload && payload.data && payload.data.message) ? String(payload.data.message) : failedText;
                    setMathStatus(errMsg, 'error');

                    if (errCode === 'rate_limited') {
                        verifyBtn.textContent = verifyButtonText;
                        verifyBtn.disabled = false;
                        refreshBtn.disabled = false;
                        imgBox.disabled = false;
                        input.readOnly = false;
                        return;
                    }

                    loadChallenge({
                        keepMessage: true,
                        keepErrorState: true
                    }).then(function () {
                        input.focus();
                    });
                })
                .catch(function () {
                    state.verifying = false;
                    verifiedInput.value = 'false';
                    container.classList.remove('verified');
                    container.classList.add('is-error');
                    verifyBtn.textContent = verifyButtonText;
                    verifyBtn.disabled = false;
                    refreshBtn.disabled = false;
                    imgBox.disabled = false;
                    input.readOnly = false;
                    setMathStatus(failedText, 'error');
                });
        }

        state.loadChallenge = loadChallenge;
        state.reset = function () {
            if (state.verifying) {
                return;
            }
            loadChallenge();
        };

        input.addEventListener('input', function () {
            var sanitized = String(input.value || '').replace(/[^\d]/g, '').slice(0, 4);
            if (input.value !== sanitized) {
                input.value = sanitized;
            }
            if (container.classList.contains('is-error')) {
                container.classList.remove('is-error');
                setMathStatus(waitingText, '');
            }
        });

        input.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                event.stopPropagation();
                verifyCurrentAnswer();
            }
        });

        verifyBtn.addEventListener('click', function () {
            verifyCurrentAnswer();
        });

        refreshBtn.addEventListener('click', function () {
            if (!verifiedInput.value || verifiedInput.value === 'false') {
                loadChallenge();
            }
        });

        imgBox.addEventListener('click', function () {
            if (!verifiedInput.value || verifiedInput.value === 'false') {
                loadChallenge();
            }
        });

        return loadChallenge();
    }

    window.DSProviderCaptcha = {
        isAliyunProvider: function () {
            return getProvider() === 'aliyun';
        },
        isMathProvider: function () {
            return getProvider() === 'math';
        },
        getProvider: getProvider,
        getScene: getScene,
        attachAliyunCaptcha: attachAliyunCaptcha,
        attachMathCaptcha: attachMathCaptcha,
        resetContainer: resetContainer,
        resetForm: resetForm
    };
})(window, document);
