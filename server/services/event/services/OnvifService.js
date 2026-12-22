import { isDeepStrictEqual } from 'node:util';
import { setTimeout as delay } from 'node:timers/promises';
import { Onvif, Subscription } from 'onvif';
import { API, getTimestamp } from '../utils/index.js';

const requestOptions = { timeout: 10000 };

// RVX reports both topics for each transition, including changes marked "Initialized".
function motionState(notification) {
    const topic = notification.topic?._?.replace(/^[^:]+:/, '');
    let field;
    if (topic === 'VideoSource/MotionAlarm') {
        field = 'State';
    } else if (topic === 'RuleEngine/CellMotionDetector/Motion') {
        field = 'IsMotion';
    } else {
        return;
    }

    const items = notification.message?.message?.data?.simpleItem;
    const value = [items].flat().find(item => item?.name === field)?.value;
    if ([true, 1, 'true', '1'].includes(value)) return true;
    if ([false, 0, 'false', '0'].includes(value)) return false;
}

class CameraSubscription {
    controller = new AbortController();
    active = false;

    constructor(camera) {
        this.camera = camera;
    }

    async setMotion(active) {
        if (this.active === active) return;

        const { ip, host } = this.camera;
        const response = await API.motionDetection({
            date: getTimestamp(new Date()),
            ip: ip || host,
            motionActive: active,
        }, requestOptions);
        if (response?.status !== 204) {
            this.active = null;
            throw new Error('Failed to deliver motion event');
        }
        this.active = active;
    }

    async listen(signal) {
        const { host, port, username, password, useSecure } = this.camera;
        const client = new Onvif({
            hostname: host, port, username, password, useSecure,
            preserveAddress: true,
            timeout: 5000,
        });
        const sub = new Subscription(client);
        try {
            await client.connect({ media: false });
            signal.throwIfAborted();
            // Pull explicitly: subscribe() starts a separate background loop in the library.
            sub.subscription = await client.events.createPullPointSubscription({ initialTerminationTime: 'PT2M' });
            while (!signal.aborted) {
                const batch = await sub.pullMessages({ timeout: 'PT20S', signal });
                signal.throwIfAborted();
                this.retryDelay = 1000;

                for (const notification of batch.notificationMessage) {
                    signal.throwIfAborted();
                    const active = motionState(notification);
                    if (active !== undefined) await this.setMotion(active);
                }

                // Compare camera timestamps, not the server clock.
                if (!signal.aborted && Date.parse(batch.terminationTime) - Date.parse(batch.currentTime) < 60000) {
                    await sub.renew();
                }
            }
        } finally {
            await sub.unsubscribe();
            await client.close();
        }
    }

    async run() {
        const { signal } = this.controller;
        this.retryDelay = 1000;
        while (!signal.aborted) {
            try {
                await this.listen(signal);
            } catch (error) {
                if (!signal.aborted) console.error('ONVIF', this.camera.host, error.message);
            }

            // A lost connection can hide the end of a motion event.
            try {
                await this.setMotion(false);
            } catch (error) {
                console.error('ONVIF', this.camera.host, error.message);
            }
            if (signal.aborted) break;
            await delay(this.retryDelay, null, { signal }).catch(() => {
            });
            this.retryDelay = Math.min(this.retryDelay * 2, 60000);
        }
    }

    start() {
        this.task = this.run();
    }

    stop() {
        this.controller.abort();
        return this.task;
    }
}

export class OnvifService {
    cameras = new Map();
    stopped = false;

    constructor({ models, cameraRefreshInterval = 300000 }) {
        if (!Array.isArray(models) || !models.length || !models.every(model => typeof model === 'string' && /^[\w-]+$/.test(model))) {
            throw new Error('Set hw.onvif.models to a list of camera model names');
        }
        if (!Number.isInteger(cameraRefreshInterval) || cameraRefreshInterval < 1000 || cameraRefreshInterval > 2147483647) {
            throw new Error('Invalid hw.onvif.cameraRefreshInterval (milliseconds)');
        }
        this.models = new Set(models);
        this.cameraRefreshInterval = cameraRefreshInterval;
    }

    async start() {
        await this.refreshCameras();
        if (!this.stopped) {
            this.timer = setTimeout(() => this.start(), this.cameraRefreshInterval);
        }
    }

    async refreshCameras() {
        const next = new Map();
        for (const model of this.models) {
            const cameras = await API.getCameras({ model }, requestOptions);
            // Keep existing subscriptions on an API failure. HTTP 204 returns an empty list.
            if (!Array.isArray(cameras) || this.stopped) return;
            for (const camera of cameras) {
                if (!camera.streamId || !camera.host || !camera.username) continue;
                next.set(camera.streamId, camera);
            }
        }

        const removed = [];
        for (const [id, subscription] of this.cameras) {
            if (!isDeepStrictEqual(subscription.camera, next.get(id))) {
                removed.push(subscription.stop());
                this.cameras.delete(id);
            }
        }
        await Promise.all(removed);
        if (this.stopped) return;

        for (const [id, camera] of next) {
            if (this.cameras.has(id)) continue;
            const subscription = new CameraSubscription(camera);
            this.cameras.set(id, subscription);
            subscription.start();
        }
    }

    async stop() {
        this.stopped = true;
        clearTimeout(this.timer);
        await Promise.all([...this.cameras.values()].map(subscription => subscription.stop()));
        this.cameras.clear();
    }
}
