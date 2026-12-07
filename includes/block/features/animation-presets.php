<?php
/**
 * The presets of the Animations pane. Each row: the group, the label, the from and to values it writes into a tween
 * (any GSAP property; blur is the filter blur in px), and a text split when it has one. Add, remove and rename here.
 * Picking a preset in the pane writes these values; a block stores the values, never the preset.
 */

if ( ! defined( "ABSPATH" ) ) {
	exit;
}

return array (
  0 => 
  array (
    'group' => 'Fading',
    'label' => 'Fade In',
    'from' => 
    array (
      'opacity' => 0.0,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
    ),
  ),
  1 => 
  array (
    'group' => 'Fading',
    'label' => 'Fade Out',
    'from' => 
    array (
      'opacity' => 1.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
    ),
  ),
  2 => 
  array (
    'group' => 'Fading',
    'label' => 'Fade In Down',
    'from' => 
    array (
      'opacity' => 0.0,
      'y' => -1000.0,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
      'y' => 0.0,
    ),
  ),
  3 => 
  array (
    'group' => 'Fading',
    'label' => 'Fade Out Down',
    'from' => 
    array (
      'opacity' => 1.0,
      'y' => 0.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
      'y' => 1000.0,
    ),
  ),
  4 => 
  array (
    'group' => 'Fading',
    'label' => 'Fade In Left',
    'from' => 
    array (
      'opacity' => 0.0,
      'x' => -1000.0,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
      'x' => 0.0,
    ),
  ),
  5 => 
  array (
    'group' => 'Fading',
    'label' => 'Fade Out Left',
    'from' => 
    array (
      'opacity' => 1.0,
      'x' => 0.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
      'x' => -1000.0,
    ),
  ),
  6 => 
  array (
    'group' => 'Fading',
    'label' => 'Fade In Right',
    'from' => 
    array (
      'opacity' => 0.0,
      'x' => 1000.0,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
      'x' => 0.0,
    ),
  ),
  7 => 
  array (
    'group' => 'Fading',
    'label' => 'Fade Out Right',
    'from' => 
    array (
      'opacity' => 1.0,
      'x' => 0.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
      'x' => 1000.0,
    ),
  ),
  8 => 
  array (
    'group' => 'Fading',
    'label' => 'Fade In Up',
    'from' => 
    array (
      'opacity' => 0.0,
      'y' => 1000.0,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
      'y' => 0.0,
    ),
  ),
  9 => 
  array (
    'group' => 'Fading',
    'label' => 'Fade Out Up',
    'from' => 
    array (
      'opacity' => 1.0,
      'y' => 0.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
      'y' => -1000.0,
    ),
  ),
  10 => 
  array (
    'group' => 'Fading',
    'label' => 'Fade In Top Left',
    'from' => 
    array (
      'opacity' => 0.0,
      'x' => -1000.0,
      'y' => -1000.0,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
      'x' => 0.0,
      'y' => 0.0,
    ),
  ),
  11 => 
  array (
    'group' => 'Fading',
    'label' => 'Fade Out Top Left',
    'from' => 
    array (
      'opacity' => 1.0,
      'x' => 0.0,
      'y' => 0.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
      'x' => -1000.0,
      'y' => -1000.0,
    ),
  ),
  12 => 
  array (
    'group' => 'Fading',
    'label' => 'Fade In Top Right',
    'from' => 
    array (
      'opacity' => 0.0,
      'x' => 1000.0,
      'y' => -1000.0,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
      'x' => 0.0,
      'y' => 0.0,
    ),
  ),
  13 => 
  array (
    'group' => 'Fading',
    'label' => 'Fade Out Top Right',
    'from' => 
    array (
      'opacity' => 1.0,
      'x' => 0.0,
      'y' => 0.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
      'x' => 1000.0,
      'y' => -1000.0,
    ),
  ),
  14 => 
  array (
    'group' => 'Fading',
    'label' => 'Fade In Bottom Left',
    'from' => 
    array (
      'opacity' => 0.0,
      'x' => -1000.0,
      'y' => 1000.0,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
      'x' => 0.0,
      'y' => 0.0,
    ),
  ),
  15 => 
  array (
    'group' => 'Fading',
    'label' => 'Fade Out Bottom Left',
    'from' => 
    array (
      'opacity' => 1.0,
      'x' => 0.0,
      'y' => 0.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
      'x' => -1000.0,
      'y' => 1000.0,
    ),
  ),
  16 => 
  array (
    'group' => 'Fading',
    'label' => 'Fade In Bottom Right',
    'from' => 
    array (
      'opacity' => 0.0,
      'x' => 1000.0,
      'y' => 1000.0,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
      'x' => 0.0,
      'y' => 0.0,
    ),
  ),
  17 => 
  array (
    'group' => 'Fading',
    'label' => 'Fade Out Bottom Right',
    'from' => 
    array (
      'opacity' => 1.0,
      'x' => 0.0,
      'y' => 0.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
      'x' => 1000.0,
      'y' => 1000.0,
    ),
  ),
  18 => 
  array (
    'group' => 'Zooming',
    'label' => 'Zoom In',
    'from' => 
    array (
      'opacity' => 0.0,
      'scale' => 0.8,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
      'scale' => 1.0,
    ),
  ),
  19 => 
  array (
    'group' => 'Zooming',
    'label' => 'Zoom Out',
    'from' => 
    array (
      'opacity' => 1.0,
      'scale' => 1.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
      'scale' => 0.8,
    ),
  ),
  20 => 
  array (
    'group' => 'Zooming',
    'label' => 'Zoom In Down',
    'from' => 
    array (
      'opacity' => 0.0,
      'scale' => 0.8,
      'y' => -1000.0,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
      'scale' => 1.0,
      'y' => 0.0,
    ),
  ),
  21 => 
  array (
    'group' => 'Zooming',
    'label' => 'Zoom Out Down',
    'from' => 
    array (
      'opacity' => 1.0,
      'scale' => 1.0,
      'y' => 0.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
      'scale' => 0.8,
      'y' => 1000.0,
    ),
  ),
  22 => 
  array (
    'group' => 'Zooming',
    'label' => 'Zoom In Left',
    'from' => 
    array (
      'opacity' => 0.0,
      'scale' => 0.8,
      'x' => -1000.0,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
      'scale' => 1.0,
      'x' => 0.0,
    ),
  ),
  23 => 
  array (
    'group' => 'Zooming',
    'label' => 'Zoom Out Left',
    'from' => 
    array (
      'opacity' => 1.0,
      'scale' => 1.0,
      'x' => 0.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
      'scale' => 0.8,
      'x' => -1000.0,
    ),
  ),
  24 => 
  array (
    'group' => 'Zooming',
    'label' => 'Zoom In Right',
    'from' => 
    array (
      'opacity' => 0.0,
      'scale' => 0.8,
      'x' => 1000.0,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
      'scale' => 1.0,
      'x' => 0.0,
    ),
  ),
  25 => 
  array (
    'group' => 'Zooming',
    'label' => 'Zoom Out Right',
    'from' => 
    array (
      'opacity' => 1.0,
      'scale' => 1.0,
      'x' => 0.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
      'scale' => 0.8,
      'x' => 1000.0,
    ),
  ),
  26 => 
  array (
    'group' => 'Zooming',
    'label' => 'Zoom In Up',
    'from' => 
    array (
      'opacity' => 0.0,
      'scale' => 0.8,
      'y' => 1000.0,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
      'scale' => 1.0,
      'y' => 0.0,
    ),
  ),
  27 => 
  array (
    'group' => 'Zooming',
    'label' => 'Zoom Out Up',
    'from' => 
    array (
      'opacity' => 1.0,
      'scale' => 1.0,
      'y' => 0.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
      'scale' => 0.8,
      'y' => -1000.0,
    ),
  ),
  28 => 
  array (
    'group' => 'Zooming',
    'label' => 'Slide In Down',
    'from' => 
    array (
      'y' => -1000.0,
    ),
    'to' => 
    array (
      'y' => 0.0,
    ),
  ),
  29 => 
  array (
    'group' => 'Zooming',
    'label' => 'Slide Out Down',
    'from' => 
    array (
      'y' => 0.0,
    ),
    'to' => 
    array (
      'y' => 1000.0,
    ),
  ),
  30 => 
  array (
    'group' => 'Zooming',
    'label' => 'Slide In Left',
    'from' => 
    array (
      'x' => -1000.0,
    ),
    'to' => 
    array (
      'x' => 0.0,
    ),
  ),
  31 => 
  array (
    'group' => 'Zooming',
    'label' => 'Slide Out Left',
    'from' => 
    array (
      'x' => 0.0,
    ),
    'to' => 
    array (
      'x' => -1000.0,
    ),
  ),
  32 => 
  array (
    'group' => 'Zooming',
    'label' => 'Slide In Right',
    'from' => 
    array (
      'x' => 1000.0,
    ),
    'to' => 
    array (
      'x' => 0.0,
    ),
  ),
  33 => 
  array (
    'group' => 'Zooming',
    'label' => 'Slide Out Right',
    'from' => 
    array (
      'x' => 0.0,
    ),
    'to' => 
    array (
      'x' => 1000.0,
    ),
  ),
  34 => 
  array (
    'group' => 'Zooming',
    'label' => 'Slide In Up',
    'from' => 
    array (
      'y' => 1000.0,
    ),
    'to' => 
    array (
      'y' => 0.0,
    ),
  ),
  35 => 
  array (
    'group' => 'Zooming',
    'label' => 'Slide Out Up',
    'from' => 
    array (
      'y' => 0.0,
    ),
    'to' => 
    array (
      'y' => -1000.0,
    ),
  ),
  36 => 
  array (
    'group' => 'Zooming',
    'label' => 'Slide In Left 100%',
    'from' => 
    array (
      'xPercent' => -100.0,
    ),
    'to' => 
    array (
      'xPercent' => 0.0,
    ),
  ),
  37 => 
  array (
    'group' => 'Zooming',
    'label' => 'Slide In Right 100%',
    'from' => 
    array (
      'xPercent' => 0.0,
    ),
    'to' => 
    array (
      'xPercent' => -100.0,
    ),
  ),
  38 => 
  array (
    'group' => 'Zooming',
    'label' => 'Slide In Left 150%',
    'from' => 
    array (
      'xPercent' => -150.0,
    ),
    'to' => 
    array (
      'xPercent' => 0.0,
    ),
  ),
  39 => 
  array (
    'group' => 'Zooming',
    'label' => 'Slide In Right 150%',
    'from' => 
    array (
      'xPercent' => 0.0,
    ),
    'to' => 
    array (
      'xPercent' => -150.0,
    ),
  ),
  40 => 
  array (
    'group' => 'Zooming',
    'label' => 'Slide In Left 3000px',
    'from' => 
    array (
      'x' => -3000.0,
    ),
    'to' => 
    array (
      'xPercent' => 0.0,
    ),
  ),
  41 => 
  array (
    'group' => 'Zooming',
    'label' => 'Slide In Right 3000px',
    'from' => 
    array (
      'xPercent' => 0.0,
    ),
    'to' => 
    array (
      'x' => -3000.0,
    ),
  ),
  42 => 
  array (
    'group' => 'Zooming',
    'label' => 'Slide In Left 100px',
    'from' => 
    array (
      'x' => -100.0,
    ),
    'to' => 
    array (
      'x' => 0.0,
    ),
  ),
  43 => 
  array (
    'group' => 'Zooming',
    'label' => 'Slide In Right 100px',
    'from' => 
    array (
      'x' => 0.0,
    ),
    'to' => 
    array (
      'x' => -100.0,
    ),
  ),
  44 => 
  array (
    'group' => 'Zooming',
    'label' => 'Slide In Top 100px',
    'from' => 
    array (
      'y' => 100.0,
    ),
    'to' => 
    array (
      'y' => 0.0,
    ),
  ),
  45 => 
  array (
    'group' => 'Zooming',
    'label' => 'Slide In Bottom 100px',
    'from' => 
    array (
      'y' => -100.0,
    ),
    'to' => 
    array (
      'y' => 0.0,
    ),
  ),
  46 => 
  array (
    'group' => 'Rotating',
    'label' => 'Rotate 3',
    'from' => 
    array (
      'rotation' => 0.0,
    ),
    'to' => 
    array (
      'rotation' => 3.0,
    ),
  ),
  47 => 
  array (
    'group' => 'Rotating',
    'label' => 'Rotate 5',
    'from' => 
    array (
      'rotation' => 0.0,
    ),
    'to' => 
    array (
      'rotation' => 5.0,
    ),
  ),
  48 => 
  array (
    'group' => 'Rotating',
    'label' => 'Rotate 15',
    'from' => 
    array (
      'rotation' => 0.0,
    ),
    'to' => 
    array (
      'rotation' => 15.0,
    ),
  ),
  49 => 
  array (
    'group' => 'Rotating',
    'label' => 'Rotate 45',
    'from' => 
    array (
      'rotation' => 0.0,
    ),
    'to' => 
    array (
      'rotation' => 45.0,
    ),
  ),
  50 => 
  array (
    'group' => 'Rotating',
    'label' => 'Rotate 90',
    'from' => 
    array (
      'rotation' => 0.0,
    ),
    'to' => 
    array (
      'rotation' => 90.0,
    ),
  ),
  51 => 
  array (
    'group' => 'Rotating',
    'label' => 'Rotate 180',
    'from' => 
    array (
      'rotation' => 0.0,
    ),
    'to' => 
    array (
      'rotation' => 180.0,
    ),
  ),
  52 => 
  array (
    'group' => 'Rotating',
    'label' => 'Rotate 360',
    'from' => 
    array (
      'rotation' => 0.0,
    ),
    'to' => 
    array (
      'rotation' => 360.0,
    ),
  ),
  53 => 
  array (
    'group' => 'Rotating',
    'label' => 'Rotate -3',
    'from' => 
    array (
      'rotation' => 0.0,
    ),
    'to' => 
    array (
      'rotation' => -3.0,
    ),
  ),
  54 => 
  array (
    'group' => 'Rotating',
    'label' => 'Rotate -5',
    'from' => 
    array (
      'rotation' => 0.0,
    ),
    'to' => 
    array (
      'rotation' => -5.0,
    ),
  ),
  55 => 
  array (
    'group' => 'Rotating',
    'label' => 'Rotate -15',
    'from' => 
    array (
      'rotation' => 0.0,
    ),
    'to' => 
    array (
      'rotation' => -15.0,
    ),
  ),
  56 => 
  array (
    'group' => 'Rotating',
    'label' => 'Rotate -45',
    'from' => 
    array (
      'rotation' => 0.0,
    ),
    'to' => 
    array (
      'rotation' => -45.0,
    ),
  ),
  57 => 
  array (
    'group' => 'Rotating',
    'label' => 'Rotate -90',
    'from' => 
    array (
      'rotation' => 0.0,
    ),
    'to' => 
    array (
      'rotation' => -90.0,
    ),
  ),
  58 => 
  array (
    'group' => 'Rotating',
    'label' => 'Rotate -180',
    'from' => 
    array (
      'rotation' => 0.0,
    ),
    'to' => 
    array (
      'rotation' => -180.0,
    ),
  ),
  59 => 
  array (
    'group' => 'Rotating',
    'label' => 'Rotate -360',
    'from' => 
    array (
      'rotation' => 0.0,
    ),
    'to' => 
    array (
      'rotation' => -360.0,
    ),
  ),
  60 => 
  array (
    'group' => 'Rotating',
    'label' => 'Rotate In',
    'from' => 
    array (
      'opacity' => 0.0,
      'rotation' => -200.0,
      'scale' => 0.8,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
      'rotation' => 0.0,
      'scale' => 1.0,
    ),
  ),
  61 => 
  array (
    'group' => 'Rotating',
    'label' => 'Rotate Out',
    'from' => 
    array (
      'opacity' => 1.0,
      'rotation' => 0.0,
      'scale' => 1.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
      'rotation' => 200.0,
      'scale' => 0.8,
    ),
  ),
  62 => 
  array (
    'group' => 'Rotating',
    'label' => 'Rotate In Down Left',
    'from' => 
    array (
      'opacity' => 0.0,
      'rotation' => -90.0,
      'y' => -1000.0,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
      'rotation' => 0.0,
      'y' => 0.0,
    ),
  ),
  63 => 
  array (
    'group' => 'Rotating',
    'label' => 'Rotate Out Down Left',
    'from' => 
    array (
      'opacity' => 1.0,
      'rotation' => 0.0,
      'y' => 0.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
      'rotation' => 90.0,
      'y' => 1000.0,
    ),
  ),
  64 => 
  array (
    'group' => 'Rotating',
    'label' => 'Rotate In Down Right',
    'from' => 
    array (
      'opacity' => 0.0,
      'rotation' => 90.0,
      'y' => -1000.0,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
      'rotation' => 0.0,
      'y' => 0.0,
    ),
  ),
  65 => 
  array (
    'group' => 'Rotating',
    'label' => 'Rotate Out Down Right',
    'from' => 
    array (
      'opacity' => 1.0,
      'rotation' => 0.0,
      'y' => 0.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
      'rotation' => -90.0,
      'y' => 1000.0,
    ),
  ),
  66 => 
  array (
    'group' => 'Rotating',
    'label' => 'Rotate In Up Left',
    'from' => 
    array (
      'opacity' => 0.0,
      'rotation' => -90.0,
      'y' => 1000.0,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
      'rotation' => 0.0,
      'y' => 0.0,
    ),
  ),
  67 => 
  array (
    'group' => 'Rotating',
    'label' => 'Rotate Out Up Left',
    'from' => 
    array (
      'opacity' => 1.0,
      'rotation' => 0.0,
      'y' => 0.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
      'rotation' => 90.0,
      'y' => -1000.0,
    ),
  ),
  68 => 
  array (
    'group' => 'Rotating',
    'label' => 'Rotate In Up Right',
    'from' => 
    array (
      'opacity' => 0.0,
      'rotation' => 90.0,
      'y' => 1000.0,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
      'rotation' => 0.0,
      'y' => 0.0,
    ),
  ),
  69 => 
  array (
    'group' => 'Rotating',
    'label' => 'Rotate Out Up Right',
    'from' => 
    array (
      'opacity' => 1.0,
      'rotation' => 0.0,
      'y' => 0.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
      'rotation' => -90.0,
      'y' => -1000.0,
    ),
  ),
  70 => 
  array (
    'group' => '3D & position',
    'label' => 'Flip In X',
    'from' => 
    array (
      'opacity' => 0.0,
      'rotationX' => 90.0,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
      'rotationX' => 0.0,
    ),
  ),
  71 => 
  array (
    'group' => '3D & position',
    'label' => 'Flip Out X',
    'from' => 
    array (
      'opacity' => 1.0,
      'rotationX' => 0.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
      'rotationX' => 90.0,
    ),
  ),
  72 => 
  array (
    'group' => '3D & position',
    'label' => 'Flip In Y',
    'from' => 
    array (
      'opacity' => 0.0,
      'rotationY' => 90.0,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
      'rotationY' => 0.0,
    ),
  ),
  73 => 
  array (
    'group' => '3D & position',
    'label' => 'Flip Out Y',
    'from' => 
    array (
      'opacity' => 1.0,
      'rotationY' => 0.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
      'rotationY' => 90.0,
    ),
  ),
  74 => 
  array (
    'group' => '3D & position',
    'label' => 'Flip In 3D',
    'from' => 
    array (
      'opacity' => 0.0,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
    ),
  ),
  75 => 
  array (
    'group' => '3D & position',
    'label' => 'Flip Out 3D',
    'from' => 
    array (
      'opacity' => 1.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
    ),
  ),
  76 => 
  array (
    'group' => '3D & position',
    'label' => 'Cube Rotate In',
    'from' => 
    array (
      'opacity' => 0.0,
      'rotationY' => 90.0,
      'scale' => 0.8,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
      'rotationY' => 0.0,
      'scale' => 1.0,
    ),
  ),
  77 => 
  array (
    'group' => '3D & position',
    'label' => 'Cube Rotate Out',
    'from' => 
    array (
      'opacity' => 1.0,
      'rotationY' => 0.0,
      'scale' => 1.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
      'rotationY' => 90.0,
      'scale' => 0.8,
    ),
  ),
  78 => 
  array (
    'group' => '3D & position',
    'label' => 'Card Flip In',
    'from' => 
    array (
      'opacity' => 0.0,
      'rotationY' => 180.0,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
      'rotationY' => 0.0,
    ),
  ),
  79 => 
  array (
    'group' => '3D & position',
    'label' => 'Card Flip Out',
    'from' => 
    array (
      'opacity' => 1.0,
      'rotationY' => 0.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
      'rotationY' => 180.0,
    ),
  ),
  80 => 
  array (
    'group' => 'Blur & focus',
    'label' => 'Blur In',
    'from' => 
    array (
      'opacity' => 0.0,
      'blur' => 10.0,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
      'blur' => 0.0,
    ),
  ),
  81 => 
  array (
    'group' => 'Blur & focus',
    'label' => 'Blur Out',
    'from' => 
    array (
      'opacity' => 1.0,
      'blur' => 0.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
      'blur' => 10.0,
    ),
  ),
  82 => 
  array (
    'group' => 'Blur & focus',
    'label' => 'Focus In',
    'from' => 
    array (
      'blur' => 10.0,
    ),
    'to' => 
    array (
      'blur' => 0.0,
    ),
  ),
  83 => 
  array (
    'group' => 'Blur & focus',
    'label' => 'Focus Out',
    'from' => 
    array (
      'blur' => 0.0,
    ),
    'to' => 
    array (
      'blur' => 10.0,
    ),
  ),
  84 => 
  array (
    'group' => 'Morphing',
    'label' => 'Morph In',
    'from' => 
    array (
      'borderradius' => '50%',
    ),
    'to' => 
    array (
      'borderradius' => '0%',
    ),
  ),
  85 => 
  array (
    'group' => 'Morphing',
    'label' => 'Morph Out',
    'from' => 
    array (
      'borderradius' => '0%',
    ),
    'to' => 
    array (
      'borderradius' => '50%',
    ),
  ),
  86 => 
  array (
    'group' => 'Morphing',
    'label' => 'Blob Morph In (Legacy)',
    'from' => 
    array (
      'scale' => 1.0,
      'skewX' => 30.0,
    ),
    'to' => 
    array (
      'scale' => 1.0,
      'skewX' => 0.0,
    ),
  ),
  87 => 
  array (
    'group' => 'Morphing',
    'label' => 'Blob Morph Out (Legacy)',
    'from' => 
    array (
      'scale' => 1.0,
      'skewX' => 0.0,
    ),
    'to' => 
    array (
      'scale' => 1.0,
      'skewX' => 30.0,
    ),
  ),
  88 => 
  array (
    'group' => 'Light speed',
    'label' => 'Light Speed In Right',
    'from' => 
    array (
      'xPercent' => 100.0,
      'skewX' => -30.0,
    ),
    'to' => 
    array (
      'xPercent' => 0.0,
      'skewX' => 0.0,
    ),
  ),
  89 => 
  array (
    'group' => 'Light speed',
    'label' => 'Light Speed Out Right',
    'from' => 
    array (
      'xPercent' => 0.0,
      'skewX' => 0.0,
    ),
    'to' => 
    array (
      'xPercent' => 100.0,
      'skewX' => 30.0,
    ),
  ),
  90 => 
  array (
    'group' => 'Light speed',
    'label' => 'Light Speed In Left',
    'from' => 
    array (
      'xPercent' => -100.0,
      'skewX' => 30.0,
    ),
    'to' => 
    array (
      'xPercent' => 0.0,
      'skewX' => 0.0,
    ),
  ),
  91 => 
  array (
    'group' => 'Light speed',
    'label' => 'Light Speed Out Left',
    'from' => 
    array (
      'xPercent' => 0.0,
      'skewX' => 0.0,
    ),
    'to' => 
    array (
      'xPercent' => -100.0,
      'skewX' => -30.0,
    ),
  ),
  92 => 
  array (
    'group' => 'Specials',
    'label' => 'Roll In',
    'from' => 
    array (
      'xPercent' => -100.0,
      'rotation' => -120.0,
    ),
    'to' => 
    array (
      'xPercent' => 0.0,
      'rotation' => 0.0,
    ),
  ),
  93 => 
  array (
    'group' => 'Specials',
    'label' => 'Roll Out',
    'from' => 
    array (
      'xPercent' => 0.0,
      'rotation' => 0.0,
    ),
    'to' => 
    array (
      'xPercent' => 100.0,
      'rotation' => 120.0,
    ),
  ),
  94 => 
  array (
    'group' => 'Specials',
    'label' => 'Hinge',
    'from' => 
    array (
      'rotation' => 0.0,
    ),
    'to' => 
    array (
      'rotation' => 80.0,
      'opacity' => 0.0,
    ),
  ),
  95 => 
  array (
    'group' => 'Specials',
    'label' => 'Jack In The Box',
    'from' => 
    array (
      'scale' => 0.1,
      'rotation' => 30.0,
      'opacity' => 0.0,
    ),
    'to' => 
    array (
      'scale' => 1.0,
      'rotation' => 0.0,
      'opacity' => 1.0,
    ),
  ),
  96 => 
  array (
    'group' => 'Specials',
    'label' => 'Drop In',
    'from' => 
    array (
      'y' => -200.0,
      'opacity' => 0.0,
    ),
    'to' => 
    array (
      'y' => 0.0,
      'opacity' => 1.0,
    ),
  ),
  97 => 
  array (
    'group' => 'Specials',
    'label' => 'Drop Out',
    'from' => 
    array (
      'y' => 0.0,
      'opacity' => 1.0,
    ),
    'to' => 
    array (
      'y' => 200.0,
      'opacity' => 0.0,
    ),
  ),
  98 => 
  array (
    'group' => 'Specials',
    'label' => 'Explode In',
    'from' => 
    array (
      'scale' => 0.0,
      'opacity' => 0.0,
    ),
    'to' => 
    array (
      'scale' => 1.0,
      'opacity' => 1.0,
    ),
  ),
  99 => 
  array (
    'group' => 'Specials',
    'label' => 'Explode Out',
    'from' => 
    array (
      'scale' => 1.0,
      'opacity' => 1.0,
    ),
    'to' => 
    array (
      'scale' => 2.0,
      'opacity' => 0.0,
    ),
  ),
  100 => 
  array (
    'group' => 'Specials',
    'label' => 'Puff In',
    'from' => 
    array (
      'scale' => 0.2,
      'opacity' => 0.0,
    ),
    'to' => 
    array (
      'scale' => 1.0,
      'opacity' => 1.0,
    ),
  ),
  101 => 
  array (
    'group' => 'Specials',
    'label' => 'Smoke In',
    'from' => 
    array (
      'y' => 1000.0,
      'scale' => 0.0,
      'opacity' => 0.0,
    ),
    'to' => 
    array (
      'y' => 0.0,
      'scale' => 1.0,
      'opacity' => 1.0,
    ),
  ),
  102 => 
  array (
    'group' => 'Specials',
    'label' => 'Smoke Out',
    'from' => 
    array (
      'y' => 0.0,
      'scale' => 1.0,
      'opacity' => 1.0,
    ),
    'to' => 
    array (
      'y' => -1000.0,
      'scale' => 2.0,
      'opacity' => 0.0,
    ),
  ),
  103 => 
  array (
    'group' => 'Specials',
    'label' => 'Firework In',
    'from' => 
    array (
      'scale' => 0.5,
      'opacity' => 0.0,
    ),
    'to' => 
    array (
      'scale' => 1.0,
      'opacity' => 1.0,
    ),
  ),
  104 => 
  array (
    'group' => 'Specials',
    'label' => 'Firework Out',
    'from' => 
    array (
      'scale' => 1.0,
      'opacity' => 1.0,
    ),
    'to' => 
    array (
      'scale' => 0.5,
      'opacity' => 0.0,
    ),
  ),
  105 => 
  array (
    'group' => 'Parallax & depth',
    'label' => 'Parallax In',
    'from' => 
    array (
      'y' => 80.0,
      'scale' => 1.1,
    ),
    'to' => 
    array (
      'y' => 0.0,
      'scale' => 1.0,
    ),
  ),
  106 => 
  array (
    'group' => 'Parallax & depth',
    'label' => 'Parallax Out',
    'from' => 
    array (
      'y' => 0.0,
      'scale' => 1.0,
    ),
    'to' => 
    array (
      'y' => -80.0,
      'scale' => 1.1,
    ),
  ),
  107 => 
  array (
    'group' => 'Parallax & depth',
    'label' => 'Depth In',
    'from' => 
    array (
      'transformPerspective' => 400.0,
    ),
    'to' => 
    array (
      'transformPerspective' => 400.0,
    ),
  ),
  108 => 
  array (
    'group' => 'Parallax & depth',
    'label' => 'Depth Out',
    'from' => 
    array (
      'transformPerspective' => 400.0,
    ),
    'to' => 
    array (
      'transformPerspective' => 400.0,
    ),
  ),
  109 => 
  array (
    'group' => 'Combo & complex',
    'label' => 'Zoom In Rotate',
    'from' => 
    array (
      'opacity' => 0.0,
      'scale' => 0.8,
      'rotation' => -30.0,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
      'scale' => 1.0,
      'rotation' => 0.0,
    ),
  ),
  110 => 
  array (
    'group' => 'Combo & complex',
    'label' => 'Zoom Out Rotate',
    'from' => 
    array (
      'opacity' => 1.0,
      'scale' => 1.0,
      'rotation' => 0.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
      'scale' => 0.8,
      'rotation' => 30.0,
    ),
  ),
  111 => 
  array (
    'group' => 'Combo & complex',
    'label' => 'Flip In Fade',
    'from' => 
    array (
      'rotationY' => 90.0,
      'opacity' => 0.0,
    ),
    'to' => 
    array (
      'rotationY' => 0.0,
      'opacity' => 1.0,
    ),
  ),
  112 => 
  array (
    'group' => 'Combo & complex',
    'label' => 'Flip Out Fade',
    'from' => 
    array (
      'rotationY' => 0.0,
      'opacity' => 1.0,
    ),
    'to' => 
    array (
      'rotationY' => 90.0,
      'opacity' => 0.0,
    ),
  ),
  113 => 
  array (
    'group' => 'Attention & bounce',
    'label' => 'Bounce',
    'from' => 
    array (
      'y' => 0.0,
    ),
    'to' => 
    array (
      'y' => -30.0,
    ),
  ),
  114 => 
  array (
    'group' => 'Attention & bounce',
    'label' => 'Pulse',
    'from' => 
    array (
      'scale' => 1.0,
    ),
    'to' => 
    array (
      'scale' => 1.1,
    ),
  ),
  115 => 
  array (
    'group' => 'Attention & bounce',
    'label' => 'Rubber Band',
    'from' => 
    array (
      'scaleX' => 1.25,
      'scaleY' => 0.75,
    ),
    'to' => 
    array (
      'scaleX' => 0.75,
      'scaleY' => 1.25,
    ),
  ),
  116 => 
  array (
    'group' => 'Attention & bounce',
    'label' => 'Shake',
    'from' => 
    array (
      'x' => -10.0,
    ),
    'to' => 
    array (
      'x' => 10.0,
    ),
  ),
  117 => 
  array (
    'group' => 'Attention & bounce',
    'label' => 'Shake X',
    'from' => 
    array (
      'x' => -20.0,
    ),
    'to' => 
    array (
      'x' => 20.0,
    ),
  ),
  118 => 
  array (
    'group' => 'Attention & bounce',
    'label' => 'Shake Y',
    'from' => 
    array (
      'y' => -20.0,
    ),
    'to' => 
    array (
      'y' => 20.0,
    ),
  ),
  119 => 
  array (
    'group' => 'Attention & bounce',
    'label' => 'Head Shake',
    'from' => 
    array (
      'x' => 0.0,
      'rotationY' => 0.0,
    ),
    'to' => 
    array (
      'x' => -20.0,
      'rotationY' => -20.0,
    ),
  ),
  120 => 
  array (
    'group' => 'Attention & bounce',
    'label' => 'Tada',
    'from' => 
    array (
      'scale' => 0.9,
      'rotation' => -3.0,
    ),
    'to' => 
    array (
      'scale' => 1.1,
      'rotation' => 3.0,
    ),
  ),
  121 => 
  array (
    'group' => 'Attention & bounce',
    'label' => 'Wobble',
    'from' => 
    array (
      'x' => -10.0,
      'skewX' => -5.0,
    ),
    'to' => 
    array (
      'x' => 10.0,
      'skewX' => 5.0,
    ),
  ),
  122 => 
  array (
    'group' => 'Attention & bounce',
    'label' => 'Jello',
    'from' => 
    array (
      'skewX' => 0.0,
    ),
    'to' => 
    array (
      'skewX' => 25.0,
    ),
  ),
  123 => 
  array (
    'group' => 'Attention & bounce',
    'label' => 'Heart Beat',
    'from' => 
    array (
      'scale' => 1.0,
    ),
    'to' => 
    array (
      'scale' => 1.2,
    ),
  ),
  124 => 
  array (
    'group' => 'Attention & bounce',
    'label' => 'Wiggle',
    'from' => 
    array (
      'rotation' => -8.0,
    ),
    'to' => 
    array (
      'rotation' => 8.0,
    ),
  ),
  125 => 
  array (
    'group' => 'Attention & bounce',
    'label' => 'Flicker',
    'from' => 
    array (
      'opacity' => 0.8,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
    ),
  ),
  126 => 
  array (
    'group' => 'Attention & bounce',
    'label' => 'Bounce In',
    'from' => 
    array (
      'opacity' => 0.0,
      'scale' => 0.3,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
      'scale' => 1.0,
    ),
  ),
  127 => 
  array (
    'group' => 'Attention & bounce',
    'label' => 'Bounce Out',
    'from' => 
    array (
      'opacity' => 1.0,
      'scale' => 1.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
      'scale' => 0.3,
    ),
  ),
  128 => 
  array (
    'group' => 'Attention & bounce',
    'label' => 'Bounce In Down',
    'from' => 
    array (
      'opacity' => 0.0,
      'y' => -1000.0,
      'scale' => 0.3,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
      'y' => 0.0,
      'scale' => 1.0,
    ),
  ),
  129 => 
  array (
    'group' => 'Attention & bounce',
    'label' => 'Bounce Out Down',
    'from' => 
    array (
      'opacity' => 1.0,
      'y' => 0.0,
      'scale' => 1.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
      'y' => 1000.0,
      'scale' => 0.3,
    ),
  ),
  130 => 
  array (
    'group' => 'Attention & bounce',
    'label' => 'Bounce In Left',
    'from' => 
    array (
      'opacity' => 0.0,
      'x' => -1000.0,
      'scale' => 0.3,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
      'x' => 0.0,
      'scale' => 1.0,
    ),
  ),
  131 => 
  array (
    'group' => 'Attention & bounce',
    'label' => 'Bounce Out Left',
    'from' => 
    array (
      'opacity' => 1.0,
      'x' => 0.0,
      'scale' => 1.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
      'x' => -1000.0,
      'scale' => 0.3,
    ),
  ),
  132 => 
  array (
    'group' => 'Attention & bounce',
    'label' => 'Bounce In Right',
    'from' => 
    array (
      'opacity' => 0.0,
      'x' => 1000.0,
      'scale' => 0.3,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
      'x' => 0.0,
      'scale' => 1.0,
    ),
  ),
  133 => 
  array (
    'group' => 'Attention & bounce',
    'label' => 'Bounce Out Right',
    'from' => 
    array (
      'opacity' => 1.0,
      'x' => 0.0,
      'scale' => 1.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
      'x' => 1000.0,
      'scale' => 0.3,
    ),
  ),
  134 => 
  array (
    'group' => 'Attention & bounce',
    'label' => 'Bounce In Up',
    'from' => 
    array (
      'opacity' => 0.0,
      'y' => 1000.0,
      'scale' => 0.3,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
      'y' => 0.0,
      'scale' => 1.0,
    ),
  ),
  135 => 
  array (
    'group' => 'Attention & bounce',
    'label' => 'Bounce Out Up',
    'from' => 
    array (
      'opacity' => 1.0,
      'y' => 0.0,
      'scale' => 1.0,
    ),
    'to' => 
    array (
      'opacity' => 0.0,
      'y' => -1000.0,
      'scale' => 0.3,
    ),
  ),
  136 => 
  array (
    'group' => 'Size & opacity',
    'label' => 'Scale 0 to 1',
    'from' => 
    array (
      'scale' => 0.0,
    ),
    'to' => 
    array (
      'scale' => 1.0,
    ),
  ),
  137 => 
  array (
    'group' => 'Size & opacity',
    'label' => 'Scale 10 to 1',
    'from' => 
    array (
      'scale' => 10.0,
    ),
    'to' => 
    array (
      'scale' => 1.0,
    ),
  ),
  138 => 
  array (
    'group' => 'Size & opacity',
    'label' => 'Scale 1 to 0',
    'from' => 
    array (
      'scale' => 1.0,
    ),
    'to' => 
    array (
      'scale' => 0.0,
    ),
  ),
  139 => 
  array (
    'group' => 'Size & opacity',
    'label' => 'Width 0% to 100%',
    'from' => 
    array (
      'width' => '0%',
    ),
    'to' => 
    array (
      'width' => '100%',
    ),
  ),
  140 => 
  array (
    'group' => 'Size & opacity',
    'label' => 'Width 100% to 0%',
    'from' => 
    array (
      'width' => '100%',
    ),
    'to' => 
    array (
      'width' => '0%',
    ),
  ),
  141 => 
  array (
    'group' => 'Size & opacity',
    'label' => 'Height 0% to 100%',
    'from' => 
    array (
      'height' => '0%',
    ),
    'to' => 
    array (
      'height' => '100%',
    ),
  ),
  142 => 
  array (
    'group' => 'Size & opacity',
    'label' => 'Height 100% to 0%',
    'from' => 
    array (
      'height' => '100%',
    ),
    'to' => 
    array (
      'height' => '0%',
    ),
  ),
  143 => 
  array (
    'group' => 'Size & opacity',
    'label' => 'Opacity 0.1 to 1',
    'from' => 
    array (
      'opacity' => 0.1,
    ),
    'to' => 
    array (
      'opacity' => 1.0,
    ),
  ),
  144 => 
  array (
    'group' => 'Rotating',
    'label' => 'Rotate 180 to 0',
    'from' => 
    array (
      'rotation' => 180.0,
    ),
    'to' => 
    array (
      'rotation' => 0.0,
    ),
  ),
  145 => 
  array (
    'group' => 'Morphing',
    'label' => 'Clip Blob Morph In',
    'from' => 
    array (
      'clipPath' => 'ellipse(80% 50% at 50% 50%)',
    ),
    'to' => 
    array (
      'clipPath' => 'ellipse(100% 100% at 50% 50%)',
    ),
  ),
  146 => 
  array (
    'group' => 'Morphing',
    'label' => 'Clip Blob Morph Out',
    'from' => 
    array (
      'clipPath' => 'ellipse(100% 100% at 50% 50%)',
    ),
    'to' => 
    array (
      'clipPath' => 'ellipse(80% 50% at 50% 50%)',
    ),
  ),
  147 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Clip Mask Reveal In',
    'from' => 
    array (
      'clipPath' => 'inset(100% 0 0 0)',
    ),
    'to' => 
    array (
      'clipPath' => 'inset(0 0 0 0)',
    ),
  ),
  148 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Clip Mask Reveal Out',
    'from' => 
    array (
      'clipPath' => 'inset(0 0 0 0)',
    ),
    'to' => 
    array (
      'clipPath' => 'inset(100% 0 0 0)',
    ),
  ),
  149 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Gradient Reveal In',
    'from' => 
    array (
      'backgroundcolor' => 'transparent',
    ),
    'to' => 
    array (
      'backgroundcolor' => 'linear-gradient(90deg,#fff 0%,#000 100%)',
    ),
  ),
  150 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Gradient Reveal Out',
    'from' => 
    array (
      'backgroundcolor' => 'linear-gradient(90deg,#fff 0%,#000 100%)',
    ),
    'to' => 
    array (
      'backgroundcolor' => 'transparent',
    ),
  ),
  151 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Clip Reveal In',
    'from' => 
    array (
      'clipPath' => 'circle(0% at 50% 50%)',
    ),
    'to' => 
    array (
      'clipPath' => 'circle(100% at 50% 50%)',
    ),
  ),
  152 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Clip Reveal Out',
    'from' => 
    array (
      'clipPath' => 'circle(100% at 50% 50%)',
    ),
    'to' => 
    array (
      'clipPath' => 'circle(0% at 50% 50%)',
    ),
  ),
  153 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Clip Reveal Left to Right',
    'from' => 
    array (
      'clipPath' => 'inset(0% 100% 0% 0%)',
    ),
    'to' => 
    array (
      'clipPath' => 'inset(0% 0% 0% 0%)',
    ),
  ),
  154 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Clip Hide Right to Left',
    'from' => 
    array (
      'clipPath' => 'inset(0% 0% 0% 0%)',
    ),
    'to' => 
    array (
      'clipPath' => 'inset(0% 100% 0% 0%)',
    ),
  ),
  155 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Clip Reveal Top to Bottom',
    'from' => 
    array (
      'clipPath' => 'inset(100% 0% 0% 0%)',
    ),
    'to' => 
    array (
      'clipPath' => 'inset(0% 0% 0% 0%)',
    ),
  ),
  156 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Clip Hide Bottom to Top',
    'from' => 
    array (
      'clipPath' => 'inset(0% 0% 0% 0%)',
    ),
    'to' => 
    array (
      'clipPath' => 'inset(100% 0% 0% 0%)',
    ),
  ),
  157 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Clip Reveal Diagonal Top Left',
    'from' => 
    array (
      'clipPath' => 'polygon(0% 0%, 0% 0%, 0% 0%, 0% 0%)',
    ),
    'to' => 
    array (
      'clipPath' => 'polygon(0% 0%, 100% 0%, 100% 100%, 0% 100%)',
    ),
  ),
  158 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Clip Hide Diagonal Bottom Right',
    'from' => 
    array (
      'clipPath' => 'polygon(0% 0%, 100% 0%, 100% 100%, 0% 100%)',
    ),
    'to' => 
    array (
      'clipPath' => 'polygon(100% 100%, 100% 100%, 100% 100%, 100% 100%)',
    ),
  ),
  159 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Clip Circle Center Out',
    'from' => 
    array (
      'clipPath' => 'circle(0% at 50% 50%)',
    ),
    'to' => 
    array (
      'clipPath' => 'circle(150% at 50% 50%)',
    ),
  ),
  160 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Clip Circle Out to Center',
    'from' => 
    array (
      'clipPath' => 'circle(150% at 50% 50%)',
    ),
    'to' => 
    array (
      'clipPath' => 'circle(0% at 50% 50%)',
    ),
  ),
  161 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Clip Ellipse Horizontal Reveal',
    'from' => 
    array (
      'clipPath' => 'ellipse(0% 50% at 50% 50%)',
    ),
    'to' => 
    array (
      'clipPath' => 'ellipse(100% 50% at 50% 50%)',
    ),
  ),
  162 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Clip Ellipse Vertical Reveal',
    'from' => 
    array (
      'clipPath' => 'ellipse(50% 0% at 50% 50%)',
    ),
    'to' => 
    array (
      'clipPath' => 'ellipse(50% 100% at 50% 50%)',
    ),
  ),
  163 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Clip Triangle Left Reveal',
    'from' => 
    array (
      'clipPath' => 'polygon(0% 0%, 0% 0%, 0% 100%)',
    ),
    'to' => 
    array (
      'clipPath' => 'polygon(0% 0%, 100% 50%, 0% 100%)',
    ),
  ),
  164 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Clip Triangle Right Reveal',
    'from' => 
    array (
      'clipPath' => 'polygon(100% 0%, 100% 0%, 100% 100%)',
    ),
    'to' => 
    array (
      'clipPath' => 'polygon(100% 0%, 0% 50%, 100% 100%)',
    ),
  ),
  165 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Clip Diamond Center Out',
    'from' => 
    array (
      'clipPath' => 'polygon(50% 50%, 50% 50%, 50% 50%, 50% 50%)',
    ),
    'to' => 
    array (
      'clipPath' => 'polygon(50% 0%, 100% 50%, 50% 100%, 0% 50%)',
    ),
  ),
  166 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Clip Diamond In to Center',
    'from' => 
    array (
      'clipPath' => 'polygon(50% 0%, 100% 50%, 50% 100%, 0% 50%)',
    ),
    'to' => 
    array (
      'clipPath' => 'polygon(50% 50%, 50% 50%, 50% 50%, 50% 50%)',
    ),
  ),
  167 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Clip Hexagon Center Out',
    'from' => 
    array (
      'clipPath' => 'polygon(50% 50%, 50% 50%, 50% 50%, 50% 50%, 50% 50%, 50% 50%)',
    ),
    'to' => 
    array (
      'clipPath' => 'polygon(25% 0%, 75% 0%, 100% 50%, 75% 100%, 25% 100%, 0% 50%)',
    ),
  ),
  168 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Grayscale In',
    'from' => 
    array (
      'filter' => 'grayscale(100%)',
    ),
    'to' => 
    array (
      'filter' => 'grayscale(0%)',
    ),
  ),
  169 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Grayscale Out',
    'from' => 
    array (
      'filter' => 'grayscale(0%)',
    ),
    'to' => 
    array (
      'filter' => 'grayscale(100%)',
    ),
  ),
  170 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Sepia In',
    'from' => 
    array (
      'filter' => 'sepia(100%)',
    ),
    'to' => 
    array (
      'filter' => 'sepia(0%)',
    ),
  ),
  171 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Brightness In',
    'from' => 
    array (
      'filter' => 'brightness(0%)',
    ),
    'to' => 
    array (
      'filter' => 'brightness(100%)',
    ),
  ),
  172 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Contrast In',
    'from' => 
    array (
      'filter' => 'contrast(0%)',
    ),
    'to' => 
    array (
      'filter' => 'contrast(100%)',
    ),
  ),
  173 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Desaturate In',
    'from' => 
    array (
      'filter' => 'saturate(0%)',
    ),
    'to' => 
    array (
      'filter' => 'saturate(1)',
    ),
  ),
  174 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Hue Rotate',
    'from' => 
    array (
      'filter' => 'hue-rotate(0deg)',
    ),
    'to' => 
    array (
      'filter' => 'hue-rotate(360deg)',
    ),
  ),
  175 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Skew In',
    'from' => 
    array (
      'skewX' => 45.0,
    ),
    'to' => 
    array (
      'skewX' => 0.0,
    ),
  ),
  176 => 
  array (
    'group' => 'Reveal & masking',
    'label' => 'Skew Out',
    'from' => 
    array (
      'skewX' => 0.0,
    ),
    'to' => 
    array (
      'skewX' => 45.0,
    ),
  ),
  177 => 
  array (
    'group' => '3D & position',
    'label' => 'Door Open In (Left)',
    'from' => 
    array (
      'transformOrigin' => 'left center',
      'transformPerspective' => 800.0,
      'rotationY' => -90.0,
      'backfaceVisibility' => 'visible',
    ),
    'to' => 
    array (
      'transformOrigin' => 'left center',
      'transformPerspective' => 800.0,
      'rotationY' => 0.0,
      'backfaceVisibility' => 'visible',
    ),
  ),
  178 => 
  array (
    'group' => '3D & position',
    'label' => 'Door Open In (Right)',
    'from' => 
    array (
      'transformOrigin' => 'right center',
      'transformPerspective' => 800.0,
      'rotationY' => 90.0,
      'backfaceVisibility' => 'visible',
    ),
    'to' => 
    array (
      'transformOrigin' => 'right center',
      'transformPerspective' => 800.0,
      'rotationY' => 0.0,
      'backfaceVisibility' => 'visible',
    ),
  ),
  179 => 
  array (
    'group' => '3D & position',
    'label' => 'Fold In Down',
    'from' => 
    array (
      'transformOrigin' => 'top center',
      'transformPerspective' => 800.0,
      'rotationX' => -90.0,
    ),
    'to' => 
    array (
      'transformOrigin' => 'top center',
      'transformPerspective' => 800.0,
      'rotationX' => 0.0,
    ),
  ),
  180 => 
  array (
    'group' => '3D & position',
    'label' => 'Fold In Up',
    'from' => 
    array (
      'transformOrigin' => 'bottom center',
      'transformPerspective' => 800.0,
      'rotationX' => 90.0,
    ),
    'to' => 
    array (
      'transformOrigin' => 'bottom center',
      'transformPerspective' => 800.0,
      'rotationX' => 0.0,
    ),
  ),
  181 => 
  array (
    'group' => '3D & position',
    'label' => 'Card Flip In',
    'from' => 
    array (
      'transformOrigin' => 'center center',
      'transformPerspective' => 800.0,
      'rotationY' => 180.0,
    ),
    'to' => 
    array (
      'transformOrigin' => 'center center',
      'transformPerspective' => 800.0,
      'rotationY' => 0.0,
    ),
  ),
  182 => 
  array (
    'group' => '3D & position',
    'label' => 'Card Flip Out',
    'from' => 
    array (
      'transformOrigin' => 'center center',
      'transformPerspective' => 800.0,
      'rotationY' => 0.0,
    ),
    'to' => 
    array (
      'transformOrigin' => 'center center',
      'transformPerspective' => 800.0,
      'rotationY' => 180.0,
    ),
  ),
  183 => 
  array (
    'group' => '3D & position',
    'label' => 'Pop In Z',
    'from' => 
    array (
      'scale' => 0.5,
    ),
    'to' => 
    array (
      'scale' => 1.0,
    ),
  ),
  184 => 
  array (
    'group' => '3D & position',
    'label' => 'Pop Out Z',
    'from' => 
    array (
      'scale' => 1.0,
    ),
    'to' => 
    array (
      'scale' => 0.5,
    ),
  ),
  185 => 
  array (
    'group' => '3D & position',
    'label' => 'Cube Rotate In',
    'from' => 
    array (
      'transformPerspective' => 600.0,
      'rotationY' => -180.0,
    ),
    'to' => 
    array (
      'transformPerspective' => 600.0,
      'rotationY' => 0.0,
    ),
  ),
  186 => 
  array (
    'group' => '3D & position',
    'label' => 'Cube Rotate Out',
    'from' => 
    array (
      'transformPerspective' => 600.0,
      'rotationY' => 0.0,
    ),
    'to' => 
    array (
      'transformPerspective' => 600.0,
      'rotationY' => 180.0,
    ),
  ),
  187 => 
  array (
    'group' => '3D & position',
    'label' => 'Barrel Roll In',
    'from' => 
    array (
      'transformPerspective' => 600.0,
    ),
    'to' => 
    array (
      'transformPerspective' => 600.0,
    ),
  ),
  188 => 
  array (
    'group' => '3D & position',
    'label' => 'Barrel Roll Out',
    'from' => 
    array (
      'transformPerspective' => 600.0,
    ),
    'to' => 
    array (
      'transformPerspective' => 600.0,
    ),
  ),
  189 => 
  array (
    'group' => '3D & position',
    'label' => 'Fly In (Center)',
    'from' => 
    array (
      'transformOrigin' => 'center center',
      'transformPerspective' => 1200.0,
    ),
    'to' => 
    array (
      'transformOrigin' => 'center center',
      'transformPerspective' => 1200.0,
    ),
  ),
  190 => 
  array (
    'group' => '3D & position',
    'label' => 'Fly Out (Center)',
    'from' => 
    array (
      'transformOrigin' => 'center center',
      'transformPerspective' => 1200.0,
    ),
    'to' => 
    array (
      'transformOrigin' => 'center center',
      'transformPerspective' => 1200.0,
    ),
  ),
  191 => 
  array (
    'group' => '3D & position',
    'label' => 'Peek In Left',
    'from' => 
    array (
      'transformOrigin' => 'left center',
      'transformPerspective' => 1000.0,
      'rotationY' => -60.0,
    ),
    'to' => 
    array (
      'transformOrigin' => 'left center',
      'transformPerspective' => 1000.0,
      'rotationY' => 0.0,
    ),
  ),
  192 => 
  array (
    'group' => '3D & position',
    'label' => 'Peek Out Left',
    'from' => 
    array (
      'transformOrigin' => 'left center',
      'transformPerspective' => 1000.0,
      'rotationY' => 0.0,
    ),
    'to' => 
    array (
      'transformOrigin' => 'left center',
      'transformPerspective' => 1000.0,
      'rotationY' => -60.0,
    ),
  ),
  193 => 
  array (
    'group' => '3D & position',
    'label' => 'Peek In Right',
    'from' => 
    array (
      'transformOrigin' => 'right center',
      'transformPerspective' => 1000.0,
      'rotationY' => 60.0,
    ),
    'to' => 
    array (
      'transformOrigin' => 'right center',
      'transformPerspective' => 1000.0,
      'rotationY' => 0.0,
    ),
  ),
  194 => 
  array (
    'group' => '3D & position',
    'label' => 'Peek Out Right',
    'from' => 
    array (
      'transformOrigin' => 'right center',
      'transformPerspective' => 1000.0,
      'rotationY' => 0.0,
    ),
    'to' => 
    array (
      'transformOrigin' => 'right center',
      'transformPerspective' => 1000.0,
      'rotationY' => 60.0,
    ),
  ),
  195 => 
  array (
    'group' => '3D & position',
    'label' => 'Peek In Down',
    'from' => 
    array (
      'transformOrigin' => 'top center',
      'transformPerspective' => 1000.0,
      'rotationX' => -60.0,
    ),
    'to' => 
    array (
      'transformOrigin' => 'top center',
      'transformPerspective' => 1000.0,
      'rotationX' => 0.0,
    ),
  ),
  196 => 
  array (
    'group' => '3D & position',
    'label' => 'Peek Out Down',
    'from' => 
    array (
      'transformOrigin' => 'top center',
      'transformPerspective' => 1000.0,
      'rotationX' => 0.0,
    ),
    'to' => 
    array (
      'transformOrigin' => 'top center',
      'transformPerspective' => 1000.0,
      'rotationX' => -60.0,
    ),
  ),
  197 => 
  array (
    'group' => '3D & position',
    'label' => 'Peek In Up',
    'from' => 
    array (
      'transformOrigin' => 'bottom center',
      'transformPerspective' => 1000.0,
      'rotationX' => 60.0,
    ),
    'to' => 
    array (
      'transformOrigin' => 'bottom center',
      'transformPerspective' => 1000.0,
      'rotationX' => 0.0,
    ),
  ),
  198 => 
  array (
    'group' => '3D & position',
    'label' => 'Peek Out Up',
    'from' => 
    array (
      'transformOrigin' => 'bottom center',
      'transformPerspective' => 1000.0,
      'rotationX' => 0.0,
    ),
    'to' => 
    array (
      'transformOrigin' => 'bottom center',
      'transformPerspective' => 1000.0,
      'rotationX' => 60.0,
    ),
  ),
  199 => 
  array (
    'group' => '3D & position',
    'label' => 'Tilt In Diagonal',
    'from' => 
    array (
      'transformOrigin' => 'center center',
      'transformPerspective' => 800.0,
      'rotationX' => 30.0,
      'rotationY' => -30.0,
    ),
    'to' => 
    array (
      'transformOrigin' => 'center center',
      'transformPerspective' => 800.0,
      'rotationX' => 0.0,
      'rotationY' => 0.0,
    ),
  ),
  200 => 
  array (
    'group' => '3D & position',
    'label' => 'Tilt Out Diagonal',
    'from' => 
    array (
      'transformOrigin' => 'center center',
      'transformPerspective' => 800.0,
      'rotationX' => 0.0,
      'rotationY' => 0.0,
    ),
    'to' => 
    array (
      'transformOrigin' => 'center center',
      'transformPerspective' => 800.0,
      'rotationX' => 30.0,
      'rotationY' => -30.0,
    ),
  ),
  201 => 
  array (
    'group' => '3D & position',
    'label' => 'Tunnel In',
    'from' => 
    array (
      'transformOrigin' => 'center center',
      'transformPerspective' => 1500.0,
      'scale' => 0.2,
    ),
    'to' => 
    array (
      'transformOrigin' => 'center center',
      'transformPerspective' => 1500.0,
      'scale' => 1.0,
    ),
  ),
  202 => 
  array (
    'group' => '3D & position',
    'label' => 'Tunnel Out',
    'from' => 
    array (
      'transformOrigin' => 'center center',
      'transformPerspective' => 1500.0,
      'scale' => 1.0,
    ),
    'to' => 
    array (
      'transformOrigin' => 'center center',
      'transformPerspective' => 1500.0,
      'scale' => 0.2,
    ),
  ),
  203 => 
  array (
    'group' => '3D & position',
    'label' => 'Background Position Left to Right',
    'from' => 
    array (
      'backgroundposition' => '0% 0%',
    ),
    'to' => 
    array (
      'backgroundposition' => '100% 0%',
    ),
  ),
  204 => 
  array (
    'group' => '3D & position',
    'label' => 'Background Position Right to Left',
    'from' => 
    array (
      'backgroundposition' => '100% 0%',
    ),
    'to' => 
    array (
      'backgroundposition' => '0% 0%',
    ),
  ),
  205 => 
  array (
    'group' => '3D & position',
    'label' => 'Background Position -100% to 0% (Left In)',
    'from' => 
    array (
      'backgroundposition' => '-100% 0%',
    ),
    'to' => 
    array (
      'backgroundposition' => '0% 0%',
    ),
  ),
  206 => 
  array (
    'group' => '3D & position',
    'label' => 'Background Position 0% to -100% (Left Out)',
    'from' => 
    array (
      'backgroundposition' => '0% 0%',
    ),
    'to' => 
    array (
      'backgroundposition' => '-100% 0%',
    ),
  ),
  207 => 
  array (
    'group' => '3D & position',
    'label' => 'Background Position 0% to 200% (Sweep Right)',
    'from' => 
    array (
      'backgroundposition' => '0% 0%',
    ),
    'to' => 
    array (
      'backgroundposition' => '200% 0%',
    ),
  ),
  208 => 
  array (
    'group' => '3D & position',
    'label' => 'Background Position 200% to 0% (Sweep Left In)',
    'from' => 
    array (
      'backgroundposition' => '200% 0%',
    ),
    'to' => 
    array (
      'backgroundposition' => '0% 0%',
    ),
  ),
  209 => 
  array (
    'group' => '3D & position',
    'label' => 'Background Position 100% to 200%',
    'from' => 
    array (
      'backgroundposition' => '100% 0%',
    ),
    'to' => 
    array (
      'backgroundposition' => '200% 0%',
    ),
  ),
  210 => 
  array (
    'group' => '3D & position',
    'label' => 'Background Position 200% to 100%',
    'from' => 
    array (
      'backgroundposition' => '200% 0%',
    ),
    'to' => 
    array (
      'backgroundposition' => '100% 0%',
    ),
  ),
  211 => 
  array (
    'group' => '3D & position',
    'label' => 'Background Position Top to Bottom',
    'from' => 
    array (
      'backgroundposition' => '0% 0%',
    ),
    'to' => 
    array (
      'backgroundposition' => '0% 100%',
    ),
  ),
  212 => 
  array (
    'group' => '3D & position',
    'label' => 'Background Position Bottom to Top',
    'from' => 
    array (
      'backgroundposition' => '0% 100%',
    ),
    'to' => 
    array (
      'backgroundposition' => '0% 0%',
    ),
  ),
  213 => 
  array (
    'group' => '3D & position',
    'label' => 'Background Position -100% to 0% (Top In)',
    'from' => 
    array (
      'backgroundposition' => '0% -100%',
    ),
    'to' => 
    array (
      'backgroundposition' => '0% 0%',
    ),
  ),
  214 => 
  array (
    'group' => '3D & position',
    'label' => 'Background Position 0% to -100% (Top Out)',
    'from' => 
    array (
      'backgroundposition' => '0% 0%',
    ),
    'to' => 
    array (
      'backgroundposition' => '0% -100%',
    ),
  ),
  215 => 
  array (
    'group' => '3D & position',
    'label' => 'Background Position 0% to 200% (Sweep Down)',
    'from' => 
    array (
      'backgroundposition' => '0% 0%',
    ),
    'to' => 
    array (
      'backgroundposition' => '0% 200%',
    ),
  ),
  216 => 
  array (
    'group' => '3D & position',
    'label' => 'Background Position 200% to 0% (Sweep Up In)',
    'from' => 
    array (
      'backgroundposition' => '0% 200%',
    ),
    'to' => 
    array (
      'backgroundposition' => '0% 0%',
    ),
  ),
  217 => 
  array (
    'group' => '3D & position',
    'label' => 'Background Position 100% to 200% (Bottom Extend)',
    'from' => 
    array (
      'backgroundposition' => '0% 100%',
    ),
    'to' => 
    array (
      'backgroundposition' => '0% 200%',
    ),
  ),
  218 => 
  array (
    'group' => '3D & position',
    'label' => 'Background Position 200% to 100%',
    'from' => 
    array (
      'backgroundposition' => '0% 200%',
    ),
    'to' => 
    array (
      'backgroundposition' => '0% 100%',
    ),
  ),
  219 => 
  array (
    'group' => 'Background size',
    'label' => 'Background Size 100% to 200%',
    'from' => 
    array (
      'backgroundsize' => '100% 100%',
    ),
    'to' => 
    array (
      'backgroundsize' => '200% 200%',
    ),
  ),
  220 => 
  array (
    'group' => 'Background size',
    'label' => 'Background Size 200% to 100%',
    'from' => 
    array (
      'backgroundsize' => '200% 200%',
    ),
    'to' => 
    array (
      'backgroundsize' => '100% 100%',
    ),
  ),
  221 => 
  array (
    'group' => 'Background size',
    'label' => 'Background Size 0% to 100%',
    'from' => 
    array (
      'backgroundsize' => '0% 0%',
    ),
    'to' => 
    array (
      'backgroundsize' => '100% 100%',
    ),
  ),
  222 => 
  array (
    'group' => 'Background size',
    'label' => 'Background Size 100% to 0%',
    'from' => 
    array (
      'backgroundsize' => '100% 100%',
    ),
    'to' => 
    array (
      'backgroundsize' => '0% 0%',
    ),
  ),
  223 => 
  array (
    'group' => 'Background size',
    'label' => 'Background Size 50% to 100%',
    'from' => 
    array (
      'backgroundsize' => '50% 50%',
    ),
    'to' => 
    array (
      'backgroundsize' => '100% 100%',
    ),
  ),
  224 => 
  array (
    'group' => 'Background size',
    'label' => 'Background Size 100% to 50%',
    'from' => 
    array (
      'backgroundsize' => '100% 100%',
    ),
    'to' => 
    array (
      'backgroundsize' => '50% 50%',
    ),
  ),
  225 => 
  array (
    'group' => 'Background size',
    'label' => 'Background Size Tall to Normal',
    'from' => 
    array (
      'backgroundsize' => '100% 200%',
    ),
    'to' => 
    array (
      'backgroundsize' => '100% 100%',
    ),
  ),
  226 => 
  array (
    'group' => 'Background size',
    'label' => 'Background Size Wide to Normal',
    'from' => 
    array (
      'backgroundsize' => '200% 100%',
    ),
    'to' => 
    array (
      'backgroundsize' => '100% 100%',
    ),
  ),
  227 => 
  array (
    'group' => 'Background size',
    'label' => 'Background Size Normal to Wide',
    'from' => 
    array (
      'backgroundsize' => '100% 100%',
    ),
    'to' => 
    array (
      'backgroundsize' => '200% 100%',
    ),
  ),
  228 => 
  array (
    'group' => 'Background size',
    'label' => 'Background Size Normal to Tall',
    'from' => 
    array (
      'backgroundsize' => '100% 100%',
    ),
    'to' => 
    array (
      'backgroundsize' => '100% 200%',
    ),
  ),
  229 => 
  array (
    'group' => 'Background size',
    'label' => 'Background Size Auto to Full Width',
    'from' => 
    array (
      'backgroundsize' => 'auto 100%',
    ),
    'to' => 
    array (
      'backgroundsize' => '100% 100%',
    ),
  ),
  230 => 
  array (
    'group' => 'Background size',
    'label' => 'Background Size Auto to Full Height',
    'from' => 
    array (
      'backgroundsize' => '100% auto',
    ),
    'to' => 
    array (
      'backgroundsize' => '100% 100%',
    ),
  ),
  231 => 
  array (
    'group' => 'Text',
    'label' => 'Random True',
    'from' => 
    array (
      'random' => 'true',
    ),
    'to' => 
    array (
      'random' => 'true',
    ),
  ),
  232 => 
  array (
    'group' => 'Text',
    'label' => 'Splittext True',
    'from' => 
    array (
    ),
    'to' => 
    array (
    ),
    'split' => 'chars',
  ),
  233 => 
  array (
    'group' => 'Text',
    'label' => 'Splittext Words',
    'from' => 
    array (
    ),
    'to' => 
    array (
    ),
    'split' => 'words',
  ),
  234 => 
  array (
    'group' => 'Text',
    'label' => 'Splittext Line',
    'from' => 
    array (
    ),
    'to' => 
    array (
    ),
    'split' => 'lines',
  ),
);
