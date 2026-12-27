import { useEffect, useRef, type PointerEvent } from 'react';
import { Button } from '@/components/ui/button';

export default function SignaturePad({
    disabled,
    onChange,
}: {
    disabled: boolean;
    onChange: (dataUrl: string | null) => void;
}) {
    const canvasRef = useRef<HTMLCanvasElement | null>(null);
    const drawingRef = useRef(false);
    const inkRef = useRef(false);

    useEffect(() => {
        const canvas = canvasRef.current;

        if (!canvas) {
            return;
        }

        const ratio = window.devicePixelRatio || 1;
        const width = canvas.clientWidth;
        const height = canvas.clientHeight;
        canvas.width = Math.round(width * ratio);
        canvas.height = Math.round(height * ratio);
        const context = canvas.getContext('2d');

        if (!context) {
            return;
        }

        context.scale(ratio, ratio);
        context.lineWidth = 2;
        context.lineCap = 'round';
        context.strokeStyle = '#111827';
    }, []);

    function point(event: PointerEvent<HTMLCanvasElement>) {
        const canvas = canvasRef.current;
        const box = canvas?.getBoundingClientRect();

        if (!canvas || !box) {
            return { x: 0, y: 0 };
        }

        return {
            x: event.clientX - box.left,
            y: event.clientY - box.top,
        };
    }

    function start(event: PointerEvent<HTMLCanvasElement>) {
        if (disabled) {
            return;
        }

        const canvas = canvasRef.current;
        const context = canvas?.getContext('2d');
        const next = point(event);

        if (!canvas || !context) {
            return;
        }

        drawingRef.current = true;
        canvas.setPointerCapture(event.pointerId);
        context.beginPath();
        context.moveTo(next.x, next.y);
    }

    function move(event: PointerEvent<HTMLCanvasElement>) {
        if (!drawingRef.current || disabled) {
            return;
        }

        const context = canvasRef.current?.getContext('2d');
        const next = point(event);

        if (!context) {
            return;
        }

        context.lineTo(next.x, next.y);
        context.stroke();
        inkRef.current = true;
    }

    function end() {
        if (!drawingRef.current) {
            return;
        }

        drawingRef.current = false;
        const canvas = canvasRef.current;

        if (canvas && inkRef.current) {
            onChange(canvas.toDataURL('image/png'));
        }
    }

    function clear() {
        const canvas = canvasRef.current;
        const context = canvas?.getContext('2d');

        if (!canvas || !context) {
            return;
        }

        context.clearRect(0, 0, canvas.width, canvas.height);
        inkRef.current = false;
        onChange(null);
    }

    return (
        <div className="grid gap-2">
            <canvas
                ref={canvasRef}
                className={`h-40 w-full rounded-md border bg-white ${disabled ? 'opacity-50' : 'touch-none'}`}
                onPointerDown={start}
                onPointerMove={move}
                onPointerUp={end}
                onPointerLeave={end}
            />
            <Button
                type="button"
                variant="outline"
                className="min-h-11 w-fit"
                disabled={disabled}
                onClick={clear}
            >
                Clear signature
            </Button>
        </div>
    );
}
