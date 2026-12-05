/*
 * Every exercise motion, keyed by library slug (database/data/exercises.php). Each entry is a factory returning
 * { cam, props: () => prop[], timeline } – see timeline.js and props.js.
 */
import arms from './arms.js';
import core from './core.js';
import cardio from './cardio.js';
import hinge from './hinge.js';
import legs from './legs.js';
import pull from './pull.js';
import push from './push.js';

export const MOTIONS = { ...legs, ...hinge, ...push, ...pull, ...arms, ...core, ...cardio };
