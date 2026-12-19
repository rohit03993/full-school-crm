/**
 * Task Book CRM — Industry-Grade Load & Stability Test Suite (k6)
 *
 * Safely tests concurrency, p95/p99 latency, and zero-5xx stability across core CRM hot paths:
 *   1. Public & Auth entry (/login, /portal/login, /up)
 *   2. Biometric ADMS punch storm (/iclock/cdata)
 *   3. Central Team sync ping/auth burst (/api/v1/leadsquared/ping)
 *   4. Optional authenticated Staff & Portal browsing when session cookies are provided
 *
 * SAFETY GUARD:
 *   Refuses to run against non-localhost URLs unless -e ALLOW_REMOTE=1 is passed explicitly
 *   so nobody can accidentally stress-test a live production institute database.
 *
 * Examples:
 *   k6 run tests/load/crm-load-test.js
 *   k6 run -e BASE_URL=https://staging.taskbook.co.in -e ALLOW_REMOTE=1 -e PROFILE=stress tests/load/crm-load-test.js
 *   k6 run -e BASE_URL=https://staging.taskbook.co.in -e ALLOW_REMOTE=1 -e PROFILE=soak tests/load/crm-load-test.js
 */

import http from 'k6/http';
import { check, sleep, group } from 'k6';
import { Rate, Trend } from 'k6/metrics';

const BASE_URL = (__ENV.BASE_URL || 'http://127.0.0.1:8000').replace(/\/+$/, '');
const PROFILE = (__ENV.PROFILE || 'smoke').toLowerCase(); // smoke | load | stress | soak
const ALLOW_REMOTE = __ENV.ALLOW_REMOTE === '1';
const BIOMETRIC_SN = __ENV.BIOMETRIC_SN || 'LOADTEST0001';
const LSQ_API_KEY = __ENV.LSQ_API_KEY || '';
const STAFF_COOKIE = __ENV.STAFF_COOKIE || '';

const isLocalTarget = /^https?:\/\/(127\.0\.0\.1|localhost)(:\d+)?$/i.test(BASE_URL);
if (!isLocalTarget && !ALLOW_REMOTE) {
    throw new Error(
        `Refusing to load-test remote target "${BASE_URL}" without -e ALLOW_REMOTE=1. ` +
        `Always run heavy load tests against a staging clone, never a live institute database.`
    );
}

const serverErrors = new Rate('server_5xx_errors');
const healthLatency = new Trend('health_latency_ms', true);
const loginPageLatency = new Trend('login_page_latency_ms', true);
const biometricLatency = new Trend('biometric_latency_ms', true);

const PROFILES = {
    smoke: {
        scenarios: {
            core_traffic: {
                executor: 'constant-vus',
                vus: 5,
                duration: '20s',
            },
        },
    },
    load: {
        scenarios: {
            morning_rush: {
                executor: 'ramping-vus',
                startVUs: 5,
                stages: [
                    { duration: '30s', target: 30 },
                    { duration: '1m', target: 50 },
                    { duration: '30s', target: 0 },
                ],
            },
            biometric_storm: {
                executor: 'constant-arrival-rate',
                rate: 5, // 300 punches/minute
                timeUnit: '1s',
                duration: '2m',
                preAllocatedVUs: 10,
                maxVUs: 30,
                exec: 'biometricPunchScenario',
            },
        },
    },
    stress: {
        scenarios: {
            peak_spike: {
                executor: 'ramping-vus',
                startVUs: 10,
                stages: [
                    { duration: '30s', target: 50 },
                    { duration: '1m', target: 150 },
                    { duration: '1m', target: 250 },
                    { duration: '30s', target: 0 },
                ],
            },
            biometric_storm: {
                executor: 'constant-arrival-rate',
                rate: 10, // 600 punches/minute
                timeUnit: '1s',
                duration: '2m30s',
                preAllocatedVUs: 20,
                maxVUs: 60,
                exec: 'biometricPunchScenario',
            },
        },
    },
    soak: {
        scenarios: {
            sustained_stability: {
                executor: 'constant-vus',
                vus: 40,
                duration: '30m',
            },
        },
    },
};

const selected = PROFILES[PROFILE] || PROFILES.smoke;

export const options = {
    scenarios: selected.scenarios,
    thresholds: {
        server_5xx_errors: ['rate==0'],            // Zero 500/502/503/504 errors allowed
        http_req_duration: ['p(95)<600', 'p(99)<1200'],
        health_latency_ms: ['p(95)<250'],
        login_page_latency_ms: ['p(95)<500'],
    },
};

function recordServerError(res) {
    serverErrors.add(res.status >= 500);
}

export default function () {
    group('Health probe', () => {
        const res = http.get(`${BASE_URL}/up`);
        recordServerError(res);
        healthLatency.add(res.timings.duration);
        check(res, { 'health /up is 200': (r) => r.status === 200 });
    });

    group('Staff & Student login pages', () => {
        const loginRes = http.get(`${BASE_URL}/login`);
        recordServerError(loginRes);
        loginPageLatency.add(loginRes.timings.duration);
        check(loginRes, {
            'staff /login 200': (r) => r.status === 200,
            'has nosniff header': (r) =>
                String(r.headers['X-Content-Type-Options'] || '').toLowerCase().includes('nosniff'),
        });

        const portalRes = http.get(`${BASE_URL}/portal/login`);
        recordServerError(portalRes);
        check(portalRes, { 'portal /portal/login 200': (r) => r.status === 200 });
    });

    if (LSQ_API_KEY !== '') {
        group('Central Team sync ping', () => {
            const res = http.get(`${BASE_URL}/api/v1/leadsquared/ping`, {
                headers: {
                    Accept: 'application/json',
                    'X-Api-Key': LSQ_API_KEY,
                },
            });
            recordServerError(res);
            check(res, { 'sync ping 200 or 429': (r) => r.status === 200 || r.status === 429 });
        });
    }

    if (STAFF_COOKIE !== '') {
        group('Authenticated admin hot pages', () => {
            const headers = { Cookie: STAFF_COOKIE };
            for (const path of ['/admin', '/admin/enquiries', '/admin/students']) {
                const res = http.get(`${BASE_URL}${path}`, { headers });
                recordServerError(res);
                check(res, { [`${path} 200`]: (r) => r.status === 200 });
            }
        });
    }

    sleep(0.5);
}

export function biometricPunchScenario() {
    const res = http.get(`${BASE_URL}/iclock/cdata?SN=${encodeURIComponent(BIOMETRIC_SN)}&options=all`);
    recordServerError(res);
    biometricLatency.add(res.timings.duration);
    check(res, {
        'biometric handshake 200 or 429': (r) => r.status === 200 || r.status === 429,
    });
}
