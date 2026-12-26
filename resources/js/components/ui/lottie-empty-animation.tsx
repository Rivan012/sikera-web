import type { AnimationItem } from 'lottie-web';
import lottie from 'lottie-web/build/player/lottie_light';
import { useEffect, useRef, useState } from 'react';
import emptyRedAnimation from '@/assets/lottie/empty-red.json';
import { Button } from '@/components/ui/button';
import { cn } from '@/utils';

interface LottieEmptyAnimationProps {
    className?: string;
}

const STATIC_REST_FRAME = 40;

export function LottieEmptyAnimation({ className }: LottieEmptyAnimationProps) {
    const containerRef = useRef<HTMLDivElement | null>(null);
    const animationRef = useRef<AnimationItem | null>(null);
    const [paused, setPaused] = useState(false);

    useEffect(() => {
        const container = containerRef.current;
        if (!container) {
            return;
        }

        const mediaQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
        const prefersReducedMotion = mediaQuery.matches;

        const animation = lottie.loadAnimation({
            container,
            renderer: 'svg',
            loop: true,
            autoplay: !prefersReducedMotion,
            animationData: emptyRedAnimation,
        });

        animationRef.current = animation;

        if (prefersReducedMotion) {
            animation.goToAndStop(STATIC_REST_FRAME, true);
            setPaused(true);
        } else {
            setPaused(false);
        }

        const handleMotionPreferenceChange = (event: MediaQueryListEvent) => {
            if (event.matches) {
                animation.goToAndStop(STATIC_REST_FRAME, true);
                setPaused(true);
            } else {
                animation.play();
                setPaused(false);
            }
        };

        mediaQuery.addEventListener('change', handleMotionPreferenceChange);

        return () => {
            mediaQuery.removeEventListener('change', handleMotionPreferenceChange);
            animation.destroy();
            animationRef.current = null;
        };
    }, []);

    const togglePause = () => {
        const animation = animationRef.current;
        if (!animation) {
            return;
        }

        if (paused) {
            animation.play();
            setPaused(false);
        } else {
            animation.pause();
            setPaused(true);
        }
    };

    return (
        <div className={cn('flex flex-col items-center gap-2', className)}>
            <div
                ref={containerRef}
                aria-hidden="true"
                className="aspect-square size-44 shrink-0 overflow-hidden sm:size-48"
            />

        </div>
    );
}
