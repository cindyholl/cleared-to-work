import { Check } from 'lucide-react';

export default function LessonDoneNote() {
    return (
        <p className="learner-done">
            <Check aria-hidden="true" />
            This lesson is done.
        </p>
    );
}
