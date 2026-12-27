type CmiMap = Record<string, string>;

type ScormApiOptions = {
    version: '1.2' | '2004';
    cmi: CmiMap;
    learnerId: string;
    learnerName: string;
    canTrack: boolean;
    commitUrl: string;
    onCompleted?: () => void;
};

type Scorm12Api = {
    LMSInitialize: (value: string) => string;
    LMSFinish: (value: string) => string;
    LMSGetValue: (element: string) => string;
    LMSSetValue: (element: string, value: string) => string;
    LMSCommit: (value: string) => string;
    LMSGetLastError: () => string;
    LMSGetErrorString: (code: string) => string;
    LMSGetDiagnostic: (code: string) => string;
};

type Scorm2004Api = {
    Initialize: (value: string) => string;
    Terminate: (value: string) => string;
    GetValue: (element: string) => string;
    SetValue: (element: string, value: string) => string;
    Commit: (value: string) => string;
    GetLastError: () => string;
    GetErrorString: (code: string) => string;
    GetDiagnostic: (code: string) => string;
};

declare global {
    interface Window {
        API?: Scorm12Api;
        API_1484_11?: Scorm2004Api;
    }
}

const ERRORS_12: Record<string, string> = {
    '0': 'No error',
    '101': 'General exception',
    '201': 'Invalid argument error',
    '301': 'Not initialized',
    '401': 'Not implemented error',
    '402': 'Invalid set value, element is a keyword',
    '403': 'Element is read only',
    '404': 'Element is write only',
    '405': 'Incorrect data type',
};

const ERRORS_2004: Record<string, string> = {
    '0': 'No error',
    '101': 'General exception',
    '102': 'General initialization failure',
    '103': 'Already initialized',
    '104': 'Content instance terminated',
    '111': 'General termination failure',
    '112': 'Termination before initialization',
    '113': 'Termination after termination',
    '122': 'Retrieve data before initialization',
    '123': 'Retrieve data after termination',
    '132': 'Store data before initialization',
    '133': 'Store data after termination',
    '142': 'Commit before initialization',
    '143': 'Commit after termination',
    '201': 'General argument error',
    '301': 'General get failure',
    '351': 'General set failure',
    '391': 'General commit failure',
    '401': 'Undefined data model element',
    '402': 'Unimplemented data model element',
    '403': 'Data model element value not initialized',
    '404': 'Data model element is read only',
    '405': 'Data model element is write only',
    '406': 'Data model element type mismatch',
    '407': 'Data model element value out of range',
};

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

function isFinished(status: string | undefined): boolean {
    if (!status) {
        return false;
    }

    return ['completed', 'passed', 'complete'].includes(status.toLowerCase());
}

function seedCmi(options: ScormApiOptions): CmiMap {
    const cmi = { ...options.cmi };

    if (options.version === '2004') {
        cmi['cmi.learner_id'] ??= options.learnerId;
        cmi['cmi.learner_name'] ??= options.learnerName;
        cmi['cmi.completion_status'] ??= 'unknown';
        cmi['cmi.success_status'] ??= 'unknown';
        cmi['cmi.credit'] ??= 'credit';
        cmi['cmi.mode'] ??= 'normal';
        cmi['cmi.entry'] ??= cmi['cmi.suspend_data'] || cmi['cmi.location'] ? 'resume' : 'ab-initio';
        cmi['cmi.total_time'] ??= 'PT0H0M0S';
        cmi['cmi.score._children'] ??= 'scaled,raw,min,max';
        cmi['cmi.objectives._count'] ??= '0';
        cmi['cmi.interactions._count'] ??= '0';
    } else {
        cmi['cmi.core.student_id'] ??= options.learnerId;
        cmi['cmi.core.student_name'] ??= options.learnerName;
        cmi['cmi.core.lesson_status'] ??= 'not attempted';
        cmi['cmi.core.credit'] ??= 'credit';
        cmi['cmi.core.lesson_mode'] ??= 'normal';
        cmi['cmi.core.entry'] ??=
            cmi['cmi.suspend_data'] || cmi['cmi.core.lesson_location']
                ? 'resume'
                : 'ab-initio';
        cmi['cmi.core.total_time'] ??= '0000:00:00.00';
        cmi['cmi.core.score._children'] ??= 'raw,min,max';
        cmi['cmi.core._children'] ??=
            'student_id,student_name,lesson_location,credit,lesson_status,entry,score,total_time,lesson_mode,exit,session_time';
        cmi['cmi.objectives._count'] ??= '0';
        cmi['cmi.interactions._count'] ??= '0';
    }

    return cmi;
}

function currentStatus(version: '1.2' | '2004', cmi: CmiMap): string {
    if (version === '2004') {
        if (isFinished(cmi['cmi.success_status'])) {
            return cmi['cmi.success_status'];
        }

        return cmi['cmi.completion_status'] ?? '';
    }

    return cmi['cmi.core.lesson_status'] ?? '';
}

function currentScore(version: '1.2' | '2004', cmi: CmiMap): string | null {
    const raw =
        version === '2004' ? cmi['cmi.score.raw'] : cmi['cmi.core.score.raw'];

    return raw && raw !== '' ? raw : null;
}

export function installScormApi(options: ScormApiOptions): () => void {
    const cmi = seedCmi(options);
    let initialized = false;
    let finished = false;
    let lastError = '0';
    let completedNotified = isFinished(currentStatus(options.version, cmi));

    const setError = (code: string): void => {
        lastError = code;
    };

    const persist = async (): Promise<void> => {
        if (!options.canTrack) {
            return;
        }

        const status = currentStatus(options.version, cmi);

        try {
            const response = await fetch(options.commitUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': xsrfToken(),
                },
                body: JSON.stringify({
                    cmi,
                    lesson_status: status,
                    score: currentScore(options.version, cmi),
                }),
            });

            if (!response.ok) {
                return;
            }

            const payload = (await response.json()) as { completed?: boolean };

            if (payload.completed && !completedNotified) {
                completedNotified = true;
                options.onCompleted?.();
            }
        } catch {
            // Keep the course running if a save fails; the next commit retries.
        }
    };

    const initialize = (value: string): string => {
        if (value !== '') {
            setError('201');
            return 'false';
        }

        if (initialized && !finished) {
            setError(options.version === '2004' ? '103' : '101');
            return 'false';
        }

        initialized = true;
        finished = false;
        setError('0');

        if (
            options.version === '1.2' &&
            cmi['cmi.core.lesson_status'] === 'not attempted'
        ) {
            cmi['cmi.core.lesson_status'] = 'incomplete';
        }

        if (
            options.version === '2004' &&
            cmi['cmi.completion_status'] === 'unknown'
        ) {
            cmi['cmi.completion_status'] = 'incomplete';
        }

        return 'true';
    };

    const terminate = (value: string): string => {
        if (value !== '') {
            setError('201');
            return 'false';
        }

        if (!initialized) {
            setError(options.version === '2004' ? '112' : '301');
            return 'false';
        }

        if (finished) {
            setError(options.version === '2004' ? '113' : '101');
            return 'false';
        }

        void persist();
        finished = true;
        initialized = false;
        setError('0');

        return 'true';
    };

    const getValue = (element: string): string => {
        if (!initialized) {
            setError(options.version === '2004' ? '122' : '301');
            return '';
        }

        if (!element) {
            setError('201');
            return '';
        }

        setError('0');

        if (element.endsWith('._count')) {
            return cmi[element] ?? '0';
        }

        if (element.endsWith('._children')) {
            return cmi[element] ?? '';
        }

        return cmi[element] ?? '';
    };

    const setValue = (element: string, value: string): string => {
        if (!initialized) {
            setError(options.version === '2004' ? '132' : '301');
            return 'false';
        }

        if (!element) {
            setError('201');
            return 'false';
        }

        const readOnly =
            options.version === '2004'
                ? [
                      'cmi.learner_id',
                      'cmi.learner_name',
                      'cmi.credit',
                      'cmi.mode',
                      'cmi.entry',
                      'cmi.total_time',
                      'cmi.launch_data',
                  ]
                : [
                      'cmi.core.student_id',
                      'cmi.core.student_name',
                      'cmi.core.credit',
                      'cmi.core.entry',
                      'cmi.core.total_time',
                      'cmi.core.lesson_mode',
                      'cmi.launch_data',
                  ];

        if (readOnly.includes(element) || element.endsWith('._children') || element.endsWith('._count')) {
            setError(options.version === '2004' ? '404' : '403');
            return 'false';
        }

        cmi[element] = String(value);
        setError('0');

        if (isFinished(currentStatus(options.version, cmi))) {
            void persist();
        }

        return 'true';
    };

    const commit = (value: string): string => {
        if (value !== '') {
            setError('201');
            return 'false';
        }

        if (!initialized) {
            setError(options.version === '2004' ? '142' : '301');
            return 'false';
        }

        void persist();
        setError('0');

        return 'true';
    };

    const getLastError = (): string => lastError;

    const getErrorString = (code: string): string => {
        const table = options.version === '2004' ? ERRORS_2004 : ERRORS_12;

        return table[code] ?? '';
    };

    const api12: Scorm12Api = {
        LMSInitialize: initialize,
        LMSFinish: terminate,
        LMSGetValue: getValue,
        LMSSetValue: setValue,
        LMSCommit: commit,
        LMSGetLastError: getLastError,
        LMSGetErrorString: getErrorString,
        LMSGetDiagnostic: getErrorString,
    };

    const api2004: Scorm2004Api = {
        Initialize: initialize,
        Terminate: terminate,
        GetValue: getValue,
        SetValue: setValue,
        Commit: commit,
        GetLastError: getLastError,
        GetErrorString: getErrorString,
        GetDiagnostic: getErrorString,
    };

    window.API = api12;
    window.API_1484_11 = api2004;

    const onHide = (): void => {
        if (initialized) {
            void persist();
        }
    };

    window.addEventListener('pagehide', onHide);

    return () => {
        window.removeEventListener('pagehide', onHide);
        if (window.API === api12) {
            delete window.API;
        }
        if (window.API_1484_11 === api2004) {
            delete window.API_1484_11;
        }
    };
}
