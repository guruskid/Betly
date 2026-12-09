(() => {
    const storageKey = 'predit-push-subscription-id';

    function urlBase64ToUint8Array(value) {
        const padding = '='.repeat((4 - (value.length % 4)) % 4);
        const base64 = (value + padding).replaceAll('-', '+').replaceAll('_', '/');
        const raw = atob(base64);

        return Uint8Array.from(raw, (character) => character.charCodeAt(0));
    }

    async function subscribe({ vapidPublicKey, subscribeUrl, csrfToken }) {
        if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
            throw new Error('This browser does not support web push.');
        }

        if (!vapidPublicKey) {
            throw new Error('Web push is not configured for this application.');
        }

        const permission = await Notification.requestPermission();
        if (permission !== 'granted') {
            throw new Error('Notification permission was not granted.');
        }

        const registration = await navigator.serviceWorker.register('/sw.js');
        const subscription = await registration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: urlBase64ToUint8Array(vapidPublicKey),
        });
        const response = await fetch(subscribeUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify(subscription.toJSON()),
        });

        if (!response.ok) {
            throw new Error('Unable to save the push subscription.');
        }

        const result = await response.json();
        localStorage.setItem(storageKey, String(result.id));

        return subscription;
    }

    async function unsubscribe({ unsubscribeUrl, csrfToken }) {
        const registration = await navigator.serviceWorker.getRegistration('/sw.js');
        const subscription = registration ? await registration.pushManager.getSubscription() : null;
        const subscriptionId = localStorage.getItem(storageKey);

        if (subscription) {
            await subscription.unsubscribe();
        }

        if (subscriptionId) {
            const response = await fetch(`${unsubscribeUrl}/${subscriptionId}`, {
                method: 'DELETE',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
            });

            if (!response.ok && response.status !== 404) {
                throw new Error('Unable to remove the push subscription.');
            }

            localStorage.removeItem(storageKey);
        }
    }

    window.PreditPushNotifications = { subscribe, unsubscribe };
})();
